<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber\Tests\Unit;

use AsimCreative\InvoiceNumber\ResetPolicy;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ResetPolicyTest extends TestCase
{
    private static function at(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date);
    }

    public function test_never_uses_a_single_period(): void
    {
        $this->assertSame('all', ResetPolicy::Never->periodKey(self::at('2026-01-01')));
        $this->assertSame('all', ResetPolicy::Never->periodKey(self::at('2031-07-15')));
    }

    public function test_yearly_changes_on_1_january(): void
    {
        $this->assertSame('Y2026', ResetPolicy::Yearly->periodKey(self::at('2026-12-31 23:59:59')));
        $this->assertSame('Y2027', ResetPolicy::Yearly->periodKey(self::at('2027-01-01 00:00:00')));
    }

    public function test_monthly_changes_on_the_first_of_the_month(): void
    {
        $this->assertSame('M2026-11', ResetPolicy::Monthly->periodKey(self::at('2026-11-30 23:59:59')));
        $this->assertSame('M2026-12', ResetPolicy::Monthly->periodKey(self::at('2026-12-01 00:00:00')));
    }

    public function test_daily_changes_at_midnight(): void
    {
        $this->assertSame('D2026-12-16', ResetPolicy::Daily->periodKey(self::at('2026-12-16 23:59:59')));
        $this->assertSame('D2026-12-17', ResetPolicy::Daily->periodKey(self::at('2026-12-17 00:00:00')));
    }

    public function test_fiscal_changes_on_1_july_not_1_january(): void
    {
        $june = ResetPolicy::Fiscal->periodKey(self::at('2026-06-30 23:59:59'));
        $july = ResetPolicy::Fiscal->periodKey(self::at('2026-07-01 00:00:00'));
        $january = ResetPolicy::Fiscal->periodKey(self::at('2027-01-01 00:00:00'));

        $this->assertNotSame($june, $july);
        $this->assertSame($july, $january);
        $this->assertSame('FY2026-2027@7', $july);
    }

    public function test_fiscal_key_includes_the_start_month(): void
    {
        $this->assertSame('FY2026-2027@4', ResetPolicy::Fiscal->periodKey(self::at('2026-07-01'), 4));
    }
}
