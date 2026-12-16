<?php

declare(strict_types=1);

/*
 * Runnable example without any framework:
 *
 *     php examples/plain-php.php
 */

use AsimCreative\InvoiceNumber\InvoiceNumbers;
use AsimCreative\InvoiceNumber\Store\PdoSequenceStore;

require __DIR__.'/../vendor/autoload.php';

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$store = new PdoSequenceStore($pdo);
$store->createTable();

$numbers = new InvoiceNumbers($store, [
    'invoice' => ['format' => 'INV-{YYYY}-{SEQ:5}', 'reset' => 'yearly'],
    'fbr' => ['format' => '{PREFIX}/{FY}/{SEQ:4}', 'reset' => 'fiscal', 'defaults' => ['PREFIX' => 'KHI']],
], timezone: 'Asia/Karachi');

$dates = ['2026-06-29', '2026-06-30', '2026-07-01', '2026-12-31', '2027-01-01'];

foreach ($dates as $date) {
    $at = new DateTimeImmutable($date.' 12:00', new DateTimeZone('Asia/Karachi'));

    printf(
        "%s  %-16s %s\n",
        $date,
        $numbers->next('invoice', at: $at),
        $numbers->next('fbr', at: $at),
    );
}

// Gapless numbering: a rolled back transaction releases the number again.
$pdo->beginTransaction();
$numbers->next('fbr');
$pdo->rollBack();

echo 'Next fiscal number after rollback: ', $numbers->peek('fbr'), "\n";
