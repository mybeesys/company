<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Default defaults for ZATCA settings form (optional)
    |--------------------------------------------------------------------------
    */
    'defaults' => [
        'country_code' => 'SA',
        'invoice_type' => '1100', // B2B + B2C
        'environment' => env('ZATCA_ENVIRONMENT', 'local'),
    ],
];
