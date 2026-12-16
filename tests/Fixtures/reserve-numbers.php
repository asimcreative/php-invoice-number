<?php

declare(strict_types=1);

/*
 * Worker used by the PDO concurrency test: reserves N numbers from a shared
 * SQLite database and prints one per line.
 *
 * Usage: php reserve-numbers.php <autoload> <database file> <count>
 */

use AsimCreative\InvoiceNumber\Store\PdoSequenceStore;

[, $autoload, $database, $count] = $argv;

require $autoload;

$pdo = new PDO('sqlite:'.$database, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_TIMEOUT => 30,
]);

$store = new PdoSequenceStore($pdo, maxAttempts: 10);

for ($i = 0; $i < (int) $count; $i++) {
    echo $store->next('invoice', 'all'), "\n";
}
