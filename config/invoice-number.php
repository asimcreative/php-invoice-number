<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Database
    |--------------------------------------------------------------------------
    |
    | Counters are stored in this table on this connection (null = default).
    | Call the facade inside DB::transaction() on the same connection to get
    | gapless numbers: a rolled back transaction also rolls back the counter.
    |
    */

    'connection' => env('INVOICE_NUMBER_CONNECTION'),

    'table' => 'invoice_sequences',

    // Load the bundled migration automatically. Set to false after publishing it.
    'load_migrations' => true,

    /*
    |--------------------------------------------------------------------------
    | Timezone
    |--------------------------------------------------------------------------
    |
    | Decides which day/month/year a document belongs to. null uses
    | config('app.timezone'). Series can override it individually.
    |
    */

    'timezone' => env('INVOICE_NUMBER_TIMEZONE'),

    /*
    |--------------------------------------------------------------------------
    | Series
    |--------------------------------------------------------------------------
    |
    | format:              tokens {YYYY} {YY} {MM} {M} {DD} {D} {FY} {FY:short}
    |                      {FY:long} {FY:start} {FY:end} {SEQ} {SEQ:n} and any
    |                      custom {TOKEN} supplied through "defaults" or context.
    | reset:               never, yearly, fiscal, monthly or daily.
    | start:               first number of each period.
    | fiscal_start_month:  7 = Pakistan (July-June), 4 = April-March, 1 = calendar year.
    |
    */

    'default' => 'invoice',

    'series' => [

        'invoice' => [
            'format' => 'INV-{YYYY}-{SEQ:5}',
            'reset' => 'yearly',
        ],

        'fiscal_invoice' => [
            'format' => '{PREFIX}/{FY}/{SEQ:4}',
            'reset' => 'fiscal',
            'fiscal_start_month' => 7,
            'defaults' => ['PREFIX' => 'INV'],
        ],

        'order' => [
            'format' => 'ORD-{YY}{MM}-{SEQ:4}',
            'reset' => 'monthly',
        ],

    ],

];
