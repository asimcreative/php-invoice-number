<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber;

use AsimCreative\InvoiceNumber\Store\SequenceStore;
use DateTimeInterface;
use InvalidArgumentException;
use Stringable;

/**
 * A registry of named series sharing one generator, so application code can
 * ask for numbers by name:
 *
 *     $numbers = new InvoiceNumbers($store, [
 *         'invoice' => ['format' => 'INV-{YYYY}-{SEQ:5}', 'reset' => 'yearly'],
 *         'order' => ['format' => '{PREFIX}/{FY}/{SEQ}', 'reset' => 'fiscal', 'defaults' => ['PREFIX' => 'ORD']],
 *     ]);
 *
 *     $numbers->next('invoice');   // INV-2026-00001
 */
final class InvoiceNumbers
{
    private readonly InvoiceNumberGenerator $generator;

    /**
     * @var array<string, NumberSeries>
     */
    private array $series = [];

    /**
     * @param  array<string, NumberSeries|array<string, mixed>>  $series
     * @param  string|null  $timezone  Default timezone for series that do not set one.
     */
    public function __construct(
        SequenceStore $store,
        array $series = [],
        private readonly ?string $defaultSeries = null,
        private readonly ?string $timezone = null,
    ) {
        $this->generator = new InvoiceNumberGenerator($store);

        foreach ($series as $name => $definition) {
            $this->add($definition instanceof NumberSeries ? $definition : $this->fromArray((string) $name, $definition));
        }
    }

    public function add(NumberSeries $series): self
    {
        $this->series[$series->name] = $series;

        return $this;
    }

    public function has(string $name): bool
    {
        return isset($this->series[$name]);
    }

    public function series(?string $name = null): NumberSeries
    {
        $name ??= $this->defaultSeries ?? array_key_first($this->series);

        if ($name === null || ! isset($this->series[$name])) {
            throw new InvalidArgumentException(sprintf('Number series [%s] is not defined.', $name ?? ''));
        }

        return $this->series[$name];
    }

    /**
     * @return array<string, NumberSeries>
     */
    public function all(): array
    {
        return $this->series;
    }

    /**
     * @param  array<string, scalar|Stringable|null>  $context
     */
    public function next(?string $series = null, array $context = [], ?DateTimeInterface $at = null): string
    {
        return $this->generator->next($this->series($series), $context, $at);
    }

    /**
     * @param  array<string, scalar|Stringable|null>  $context
     */
    public function peek(?string $series = null, array $context = [], ?DateTimeInterface $at = null): string
    {
        return $this->generator->peek($this->series($series), $context, $at);
    }

    public function generator(): InvoiceNumberGenerator
    {
        return $this->generator;
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function fromArray(string $name, array $definition): NumberSeries
    {
        if (! isset($definition['timezone']) && $this->timezone !== null) {
            $definition['timezone'] = $this->timezone;
        }

        /** @var array{format: string, reset?: ResetPolicy|string, start?: int, fiscal_start_month?: int, defaults?: array<string, scalar|null>, timezone?: string|null} $definition */
        return NumberSeries::fromArray($name, $definition);
    }
}
