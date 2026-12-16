<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber\Tests\Unit;

use AsimCreative\InvoiceNumber\Exception\InvalidFormatException;
use AsimCreative\InvoiceNumber\InvoiceNumberGenerator;
use AsimCreative\InvoiceNumber\NumberSeries;
use AsimCreative\InvoiceNumber\ResetPolicy;
use AsimCreative\InvoiceNumber\Store\InMemorySequenceStore;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class InvoiceNumberGeneratorTest extends TestCase
{
    private InMemorySequenceStore $store;

    private InvoiceNumberGenerator $generator;

    protected function setUp(): void
    {
        $this->store = new InMemorySequenceStore();
        $this->generator = new InvoiceNumberGenerator($this->store);
    }

    private static function at(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date, new DateTimeZone('Asia/Karachi'));
    }

    private static function series(string $format, ResetPolicy $reset, array $extra = []): NumberSeries
    {
        return new NumberSeries(
            $extra['name'] ?? 'invoice',
            $format,
            $reset,
            $extra['start'] ?? 1,
            $extra['fiscal_start_month'] ?? 7,
            $extra['defaults'] ?? [],
            $extra['timezone'] ?? 'Asia/Karachi',
        );
    }

    public function test_numbers_increase_within_a_period(): void
    {
        $series = self::series('INV-{YYYY}-{SEQ:5}', ResetPolicy::Yearly);

        $this->assertSame('INV-2026-00001', $this->generator->next($series, at: self::at('2026-03-01')));
        $this->assertSame('INV-2026-00002', $this->generator->next($series, at: self::at('2026-08-01')));
        $this->assertSame('INV-2026-00003', $this->generator->next($series, at: self::at('2026-12-31 23:59:59')));
    }

    public function test_yearly_reset_on_1_january(): void
    {
        $series = self::series('INV-{YYYY}-{SEQ:4}', ResetPolicy::Yearly);

        $this->generator->next($series, at: self::at('2026-12-31 23:59:59'));
        $this->assertSame('INV-2026-0002', $this->generator->next($series, at: self::at('2026-12-31 23:59:59')));
        $this->assertSame('INV-2027-0001', $this->generator->next($series, at: self::at('2027-01-01 00:00:00')));
    }

    public function test_monthly_reset_on_the_first_of_each_month(): void
    {
        $series = self::series('ORD-{YY}{MM}-{SEQ:3}', ResetPolicy::Monthly);

        $this->assertSame('ORD-2611-001', $this->generator->next($series, at: self::at('2026-11-30 23:59:59')));
        $this->assertSame('ORD-2611-002', $this->generator->next($series, at: self::at('2026-11-30 23:59:59')));
        $this->assertSame('ORD-2612-001', $this->generator->next($series, at: self::at('2026-12-01 00:00:00')));
        $this->assertSame('ORD-2701-001', $this->generator->next($series, at: self::at('2027-01-01 00:00:00')));
    }

    public function test_fiscal_reset_on_1_july_and_not_on_1_january(): void
    {
        $series = self::series('{PREFIX}/{FY}/{SEQ}', ResetPolicy::Fiscal, ['defaults' => ['PREFIX' => 'INV']]);

        $this->assertSame('INV/2025-26/1', $this->generator->next($series, at: self::at('2026-06-30 23:59:59')));
        $this->assertSame('INV/2026-27/1', $this->generator->next($series, at: self::at('2026-07-01 00:00:00')));
        $this->assertSame('INV/2026-27/2', $this->generator->next($series, at: self::at('2026-12-31 23:59:59')));
        $this->assertSame('INV/2026-27/3', $this->generator->next($series, at: self::at('2027-01-01 00:00:00')));
        $this->assertSame('INV/2027-28/1', $this->generator->next($series, at: self::at('2027-07-01 00:00:00')));
    }

    public function test_daily_reset(): void
    {
        $series = self::series('{YYYY}{MM}{DD}-{SEQ:3}', ResetPolicy::Daily);

        $this->generator->next($series, at: self::at('2026-12-16 09:00'));
        $this->assertSame('20261216-002', $this->generator->next($series, at: self::at('2026-12-16 23:59:59')));
        $this->assertSame('20261217-001', $this->generator->next($series, at: self::at('2026-12-17 00:00:00')));
    }

    public function test_never_reset_keeps_counting_across_years(): void
    {
        $series = self::series('C-{SEQ:6}', ResetPolicy::Never);

        $this->generator->next($series, at: self::at('2026-12-31'));
        $this->assertSame('C-000002', $this->generator->next($series, at: self::at('2031-01-01')));
    }

    public function test_dates_are_converted_to_the_series_timezone_before_picking_the_period(): void
    {
        $series = self::series('INV-{YYYY}-{SEQ}', ResetPolicy::Yearly);

        // 20:00 UTC on 31 December is already 1 January in Karachi (UTC+5).
        $utc = new DateTimeImmutable('2026-12-31 20:00:00', new DateTimeZone('UTC'));

        $this->assertSame('INV-2027-1', $this->generator->next($series, at: $utc));
    }

    public function test_custom_start_value(): void
    {
        $series = self::series('INV-{SEQ}', ResetPolicy::Never, ['start' => 1001]);

        $this->assertSame('INV-1001', $this->generator->next($series));
        $this->assertSame('INV-1002', $this->generator->next($series));
    }

    public function test_context_overrides_series_defaults(): void
    {
        $series = self::series('{PREFIX}-{SEQ}', ResetPolicy::Never, ['defaults' => ['PREFIX' => 'INV']]);

        $this->assertSame('INV-1', $this->generator->next($series));
        $this->assertSame('POS-2', $this->generator->next($series, ['PREFIX' => 'POS']));
    }

    public function test_series_with_different_names_have_separate_counters(): void
    {
        $invoice = self::series('INV-{SEQ}', ResetPolicy::Never);
        $credit = self::series('CN-{SEQ}', ResetPolicy::Never, ['name' => 'credit-note']);

        $this->generator->next($invoice);
        $this->generator->next($invoice);

        $this->assertSame('CN-1', $this->generator->next($credit));
    }

    public function test_peek_does_not_consume_a_number(): void
    {
        $series = self::series('INV-{SEQ:3}', ResetPolicy::Never);

        $this->assertSame('INV-001', $this->generator->peek($series));
        $this->assertSame('INV-001', $this->generator->peek($series));
        $this->assertSame('INV-001', $this->generator->next($series));
        $this->assertSame('INV-002', $this->generator->peek($series));
    }

    public function test_missing_context_does_not_burn_a_number(): void
    {
        $series = self::series('{BRANCH}-{SEQ}', ResetPolicy::Never);

        try {
            $this->generator->next($series);
            $this->fail('Expected an exception for the missing {BRANCH} value.');
        } catch (InvalidFormatException) {
        }

        $this->assertNull($this->store->current('invoice', 'all'));
        $this->assertSame('KHI-1', $this->generator->next($series, ['BRANCH' => 'KHI']));
    }

    public function test_period_key_is_exposed(): void
    {
        $series = self::series('{FY}-{SEQ}', ResetPolicy::Fiscal);

        $this->assertSame('FY2026-2027@7', $this->generator->period($series, self::at('2027-02-01')));
    }

    public function test_series_from_array(): void
    {
        $series = NumberSeries::fromArray('order', [
            'format' => '{PREFIX}-{YYYY}-{SEQ:4}',
            'reset' => 'yearly',
            'start' => 10,
            'defaults' => ['PREFIX' => 'ORD'],
            'timezone' => 'Asia/Karachi',
        ]);

        $this->assertSame(ResetPolicy::Yearly, $series->reset);
        $this->assertSame('ORD-2026-0010', $this->generator->next($series, at: self::at('2026-05-05')));
    }

    public function test_series_validates_its_format_up_front(): void
    {
        $this->expectException(InvalidFormatException::class);

        new NumberSeries('invoice', 'INV-{YYYY}');
    }

    public function test_series_rejects_negative_start(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new NumberSeries('invoice', '{SEQ}', start: -1);
    }
}
