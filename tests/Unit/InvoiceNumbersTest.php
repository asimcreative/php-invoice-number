<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber\Tests\Unit;

use AsimCreative\InvoiceNumber\InvoiceNumbers;
use AsimCreative\InvoiceNumber\NumberSeries;
use AsimCreative\InvoiceNumber\ResetPolicy;
use AsimCreative\InvoiceNumber\Store\InMemorySequenceStore;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class InvoiceNumbersTest extends TestCase
{
    private function numbers(?string $default = null): InvoiceNumbers
    {
        return new InvoiceNumbers(new InMemorySequenceStore(), [
            'invoice' => ['format' => 'INV-{YYYY}-{SEQ:5}', 'reset' => 'yearly'],
            'order' => ['format' => '{PREFIX}/{FY}/{SEQ}', 'reset' => 'fiscal', 'defaults' => ['PREFIX' => 'ORD']],
        ], $default, 'Asia/Karachi');
    }

    public function test_numbers_by_series_name(): void
    {
        $numbers = $this->numbers();
        $at = new DateTimeImmutable('2026-12-16 10:00', new \DateTimeZone('Asia/Karachi'));

        $this->assertSame('INV-2026-00001', $numbers->next('invoice', at: $at));
        $this->assertSame('ORD/2026-27/1', $numbers->next('order', at: $at));
        $this->assertSame('INV-2026-00002', $numbers->next('invoice', at: $at));
    }

    public function test_first_series_is_the_default_unless_configured(): void
    {
        $this->assertSame('invoice', $this->numbers()->series()->name);
        $this->assertSame('order', $this->numbers('order')->series()->name);
    }

    public function test_default_timezone_is_applied_to_array_series(): void
    {
        $this->assertSame('Asia/Karachi', $this->numbers()->series('order')->timezone->getName());
    }

    public function test_series_objects_can_be_added(): void
    {
        $numbers = $this->numbers()->add(new NumberSeries('credit-note', 'CN-{SEQ:4}', ResetPolicy::Never));

        $this->assertTrue($numbers->has('credit-note'));
        $this->assertSame('CN-0001', $numbers->peek('credit-note'));
        $this->assertSame(['invoice', 'order', 'credit-note'], array_keys($numbers->all()));
    }

    public function test_unknown_series_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Number series [quote] is not defined.');

        $this->numbers()->next('quote');
    }

    public function test_empty_registry_throws_for_the_default_series(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new InvoiceNumbers(new InMemorySequenceStore()))->next();
    }
}
