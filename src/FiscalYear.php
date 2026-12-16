<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber;

use DateTimeInterface;
use InvalidArgumentException;

/**
 * A fiscal year that starts on the first day of a given month.
 *
 * The default start month is July, matching Pakistan's fiscal year
 * (1 July 2026 - 30 June 2027 is "2026-27"). Use 4 for India or the UK-style
 * April year, 10 for the US federal year, or 1 for a calendar year.
 */
final class FiscalYear
{
    public const PAKISTAN = 7;

    public function __construct(
        public readonly int $startYear,
        public readonly int $startMonth = self::PAKISTAN,
    ) {
        if ($startMonth < 1 || $startMonth > 12) {
            throw new InvalidArgumentException("Fiscal year start month must be between 1 and 12, {$startMonth} given.");
        }
    }

    public static function fromDate(DateTimeInterface $date, int $startMonth = self::PAKISTAN): self
    {
        $year = (int) $date->format('Y');
        $month = (int) $date->format('n');

        return new self($month >= $startMonth ? $year : $year - 1, $startMonth);
    }

    /**
     * The calendar year in which the fiscal year ends.
     */
    public function endYear(): int
    {
        return $this->startMonth === 1 ? $this->startYear : $this->startYear + 1;
    }

    public function spansTwoYears(): bool
    {
        return $this->startMonth !== 1;
    }

    /**
     * "2026-27" for a July year, "2026" for a calendar year.
     */
    public function label(): string
    {
        if (! $this->spansTwoYears()) {
            return (string) $this->startYear;
        }

        return sprintf('%d-%s', $this->startYear, substr((string) $this->endYear(), -2));
    }

    /**
     * "26-27" for a July year, "26" for a calendar year.
     */
    public function shortLabel(): string
    {
        if (! $this->spansTwoYears()) {
            return substr((string) $this->startYear, -2);
        }

        return sprintf('%s-%s', substr((string) $this->startYear, -2), substr((string) $this->endYear(), -2));
    }

    /**
     * "2026-2027" for a July year, "2026" for a calendar year.
     */
    public function longLabel(): string
    {
        if (! $this->spansTwoYears()) {
            return (string) $this->startYear;
        }

        return sprintf('%d-%d', $this->startYear, $this->endYear());
    }
}
