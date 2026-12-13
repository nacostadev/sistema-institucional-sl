<?php

return [
    'pii_hmac_key' => env('PII_HMAC_KEY'),

    'codigo_acceso' => [
        'minutos' => (int) env('CODIGO_ACCESO_MINUTOS', 10),
        'intentos' => 5,
        'reenvio_segundos' => 60,
    ],

    'recuperacion' => [
        'minutos' => (int) env('RECUPERACION_MINUTOS', 60),
    ],
];
