<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber;

use DateTimeInterface;

/**
 * When the sequence starts again from its first value.
 *
 * Each policy maps a date to a period key. The store keeps one counter per
 * series and period key, so a new period automatically starts a new counter
 * and old counters are never touched again.
 */
enum ResetPolicy: string
{
    case Never = 'never';
    case Yearly = 'yearly';
    case Fiscal = 'fiscal';
    case Monthly = 'monthly';
    case Daily = 'daily';

    public function periodKey(DateTimeInterface $date, int $fiscalStartMonth = FiscalYear::PAKISTAN): string
    {
        return match ($this) {
            self::Never => 'all',
            self::Yearly => 'Y'.$date->format('Y'),
            self::Fiscal => 'FY'.FiscalYear::fromDate($date, $fiscalStartMonth)->longLabel().'@'.$fiscalStartMonth,
            self::Monthly => 'M'.$date->format('Y-m'),
            self::Daily => 'D'.$date->format('Y-m-d'),
        };
    }
}
