<?php

return [
    // Claves en el .env, nunca en el código
    'secret' => env('STRIPE_SECRET'),
    'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),

    'currency' => 'eur',
];