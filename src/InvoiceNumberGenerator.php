<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber;

use AsimCreative\InvoiceNumber\Store\SequenceStore;
use DateTimeImmutable;
use DateTimeInterface;
use Stringable;

/**
 * Hands out formatted numbers for a series, using a sequence store for the counters.
 *
 *     $generator = new InvoiceNumberGenerator(new PdoSequenceStore($pdo));
 *     $series = new NumberSeries('invoice', 'INV-{YYYY}-{SEQ:5}', ResetPolicy::Yearly);
 *
 *     $generator->next($series);   // INV-2026-00001
 *     $generator->next($series);   // INV-2026-00002
 */
final class InvoiceNumberGenerator
{
    private readonly Formatter $formatter;

    public function __construct(
        private readonly SequenceStore $store,
        ?Formatter $formatter = null,
    ) {
        $this->formatter = $formatter ?? new Formatter();
    }

    /**
     * Reserve the next value and return the formatted number.
     *
     * @param  array<string, scalar|Stringable|null>  $context  Values for tokens such as {PREFIX}; merged over the series defaults.
     * @param  DateTimeInterface|null  $at  The document date; defaults to now. Converted to the series timezone.
     */
    public function next(NumberSeries $series, array $context = [], ?DateTimeInterface $at = null): string
    {
        $date = $this->localDate($series, $at);
        $context = array_merge($series->defaults, $context);

        // Validate tokens and context before consuming a number, so a typo in
        // the context does not burn a value in the sequence.
        $this->formatter->format($series->format, $series->start, $date, $context, $series->fiscalStartMonth);

        $sequence = $this->store->next($series->name, $this->period($series, $date), $series->start);

        return $this->formatter->format($series->format, $sequence, $date, $context, $series->fiscalStartMonth);
    }

    /**
     * Show the number the next call to next() would return, without reserving it.
     * Another process may take it first, so never print this on a document.
     *
     * @param  array<string, scalar|Stringable|null>  $context
     */
    public function peek(NumberSeries $series, array $context = [], ?DateTimeInterface $at = null): string
    {
        $date = $this->localDate($series, $at);
        $current = $this->store->current($series->name, $this->period($series, $date));

        return $this->formatter->format(
            $series->format,
            $current === null ? $series->start : $current + 1,
            $date,
            array_merge($series->defaults, $context),
            $series->fiscalStartMonth,
        );
    }

    /**
     * The period key the store uses for the given date, e.g. "Y2026" or "FY2026-2027@7".
     */
    public function period(NumberSeries $series, ?DateTimeInterface $at = null): string
    {
        return $series->reset->periodKey($this->localDate($series, $at), $series->fiscalStartMonth);
    }

    private function localDate(NumberSeries $series, ?DateTimeInterface $at): DateTimeImmutable
    {
        $date = $at === null
            ? new DateTimeImmutable('now', $series->timezone)
            : DateTimeImmutable::createFromInterface($at);

        return $date->setTimezone($series->timezone);
    }
}
