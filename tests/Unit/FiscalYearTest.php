<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber\Tests\Unit;

use AsimCreative\InvoiceNumber\FiscalYear;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FiscalYearTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function pakistanDates(): iterable
    {
        yield 'first day of the year' => ['2026-07-01 00:00:00', 2026, '2026-27'];
        yield 'mid year, same calendar year' => ['2026-12-16 12:00:00', 2026, '2026-27'];
        yield 'mid year, next calendar year' => ['2027-01-01 00:00:00', 2026, '2026-27'];
        yield 'last second of the year' => ['2027-06-30 23:59:59', 2026, '2026-27'];
        yield 'previous year ends on 30 June' => ['2026-06-30 23:59:59', 2025, '2025-26'];
        yield 'century rollover' => ['2099-08-01 00:00:00', 2099, '2099-00'];
    }

    #[DataProvider('pakistanDates')]
    public function test_pakistan_fiscal_year_runs_july_to_june(string $date, int $startYear, string $label): void
    {
        $fy = FiscalYear::fromDate(new DateTimeImmutable($date));

        $this->assertSame($startYear, $fy->startYear);
        $this->assertSame($label, $fy->label());
    }

    public function test_labels(): void
    {
        $fy = new FiscalYear(2026);

        $this->assertSame('2026-27', $fy->label());
        $this->assertSame('26-27', $fy->shortLabel());
        $this->assertSame('2026-2027', $fy->longLabel());
        $this->assertSame(2027, $fy->endYear());
        $this->assertTrue($fy->spansTwoYears());
    }

    public function test_calendar_fiscal_year(): void
    {
        $fy = FiscalYear::fromDate(new DateTimeImmutable('2026-12-31'), 1);

        $this->assertSame(2026, $fy->startYear);
        $this->assertSame(2026, $fy->endYear());
        $this->assertSame('2026', $fy->label());
        $this->assertSame('26', $fy->shortLabel());
        $this->assertSame('2026', $fy->longLabel());
        $this->assertFalse($fy->spansTwoYears());
    }

    public function test_april_fiscal_year(): void
    {
        $this->assertSame('2025-26', FiscalYear::fromDate(new DateTimeImmutable('2026-03-31'), 4)->label());
        $this->assertSame('2026-27', FiscalYear::fromDate(new DateTimeImmutable('2026-04-01'), 4)->label());
    }

    public function test_invalid_start_month_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new FiscalYear(2026, 13);
    }
}
