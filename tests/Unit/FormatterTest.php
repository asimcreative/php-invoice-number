<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber\Tests\Unit;

use AsimCreative\InvoiceNumber\Exception\InvalidFormatException;
use AsimCreative\InvoiceNumber\Formatter;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FormatterTest extends TestCase
{
    private function format(string $format, int $seq = 42, string $date = '2026-12-05 10:00:00', array $context = [], int $fiscalStart = 7): string
    {
        return (new Formatter())->format($format, $seq, new DateTimeImmutable($date), $context, $fiscalStart);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function tokens(): iterable
    {
        yield 'YYYY' => ['{YYYY}-{SEQ}', '2026-42'];
        yield 'YY' => ['{YY}-{SEQ}', '26-42'];
        yield 'MM' => ['{MM}-{SEQ}', '12-42'];
        yield 'DD' => ['{DD}-{SEQ}', '05-42'];
        yield 'D' => ['{D}-{SEQ}', '5-42'];
        yield 'FY' => ['{FY}-{SEQ}', '2026-27-42'];
        yield 'FY:short' => ['{FY:short}-{SEQ}', '26-27-42'];
        yield 'FY:long' => ['{FY:long}-{SEQ}', '2026-2027-42'];
        yield 'FY:start' => ['{FY:start}-{SEQ}', '2026-42'];
        yield 'FY:end' => ['{FY:end}-{SEQ}', '2027-42'];
        yield 'SEQ' => ['{SEQ}', '42'];
        yield 'SEQ:5' => ['{SEQ:5}', '00042'];
        yield 'SEQ:1' => ['{SEQ:1}', '42'];
        yield 'literal text only around SEQ' => ['No. {SEQ}', 'No. 42'];
    }

    #[DataProvider('tokens')]
    public function test_each_token(string $format, string $expected): void
    {
        $this->assertSame($expected, $this->format($format));
    }

    public function test_single_digit_month_token(): void
    {
        $this->assertSame('7-1', $this->format('{M}-{SEQ}', 1, '2026-07-01'));
    }

    public function test_classic_invoice_format(): void
    {
        $this->assertSame('INV-2026-00042', $this->format('INV-{YYYY}-{SEQ:5}'));
    }

    public function test_prefix_and_fiscal_year_format(): void
    {
        $this->assertSame(
            'KHI/2026-27/42',
            $this->format('{PREFIX}/{FY}/{SEQ}', context: ['PREFIX' => 'KHI']),
        );
    }

    public function test_fiscal_year_in_january_belongs_to_the_previous_july(): void
    {
        $this->assertSame('2026-27/1', $this->format('{FY}/{SEQ}', 1, '2027-01-15'));
        $this->assertSame('2025-26/1', $this->format('{FY}/{SEQ}', 1, '2026-06-30'));
    }

    public function test_custom_fiscal_start_month(): void
    {
        $this->assertSame('2026-27/1', $this->format('{FY}/{SEQ}', 1, '2026-04-01', fiscalStart: 4));
        $this->assertSame('2026/1', $this->format('{FY}/{SEQ}', 1, '2026-04-01', fiscalStart: 1));
    }

    public function test_sequence_longer_than_padding_is_not_truncated(): void
    {
        $this->assertSame('123456', $this->format('{SEQ:3}', 123456));
    }

    public function test_context_keys_are_case_insensitive_and_accept_numbers(): void
    {
        $this->assertSame('B7-ORD-1', $this->format('B{BRANCH}-{TYPE}-{SEQ}', 1, context: ['branch' => 7, 'Type' => 'ORD']));
    }

    public function test_context_values_are_not_expanded_again(): void
    {
        $this->assertSame('{YYYY}-1', $this->format('{PREFIX}-{SEQ}', 1, context: ['PREFIX' => '{YYYY}']));
    }

    public function test_lowercase_braces_are_left_alone(): void
    {
        $this->assertSame('{abc}-1', $this->format('{abc}-{SEQ}', 1));
    }

    public function test_missing_context_value_throws(): void
    {
        $this->expectException(InvalidFormatException::class);
        $this->expectExceptionMessage('No value was provided for the {PREFIX} token.');

        $this->format('{PREFIX}-{SEQ}');
    }

    public function test_format_without_sequence_is_rejected(): void
    {
        $this->expectException(InvalidFormatException::class);
        $this->expectExceptionMessage('must contain a {SEQ} token');

        Formatter::validate('INV-{YYYY}');
    }

    public function test_empty_format_is_rejected(): void
    {
        $this->expectException(InvalidFormatException::class);

        Formatter::validate('  ');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidFormats(): iterable
    {
        yield 'zero padding' => ['{SEQ:0}'];
        yield 'padding too large' => ['{SEQ:21}'];
        yield 'non numeric padding' => ['{SEQ:abc}'];
        yield 'unknown fiscal variant' => ['{FY:weird}-{SEQ}'];
        yield 'argument on a date token' => ['{YYYY:2}-{SEQ}'];
        yield 'argument on a context token' => ['{PREFIX:x}-{SEQ}'];
    }

    #[DataProvider('invalidFormats')]
    public function test_invalid_token_arguments_are_rejected(string $format): void
    {
        $this->expectException(InvalidFormatException::class);

        Formatter::validate($format);
    }
}
