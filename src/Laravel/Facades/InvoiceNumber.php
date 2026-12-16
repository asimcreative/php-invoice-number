<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber\Laravel\Facades;

use AsimCreative\InvoiceNumber\InvoiceNumbers;
use Illuminate\Support\Facades\Facade;

/**
 * @method static string next(?string $series = null, array<string, mixed> $context = [], ?\DateTimeInterface $at = null)
 * @method static string peek(?string $series = null, array<string, mixed> $context = [], ?\DateTimeInterface $at = null)
 * @method static \AsimCreative\InvoiceNumber\NumberSeries series(?string $name = null)
 * @method static bool has(string $name)
 * @method static array<string, \AsimCreative\InvoiceNumber\NumberSeries> all()
 * @method static \AsimCreative\InvoiceNumber\InvoiceNumbers add(\AsimCreative\InvoiceNumber\NumberSeries $series)
 * @method static \AsimCreative\InvoiceNumber\InvoiceNumberGenerator generator()
 *
 * @see InvoiceNumbers
 */
final class InvoiceNumber extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return InvoiceNumbers::class;
    }
}
