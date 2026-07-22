<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env(
            'AWS_DEFAULT_REGION',
            'us-east-1'
        ),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' =>
                env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' =>
                env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'pagofacil' => [
        'service_token' =>
            env('PAGOFACIL_SERVICE_TOKEN'),

        'secret_token' =>
            env('PAGOFACIL_SECRET_TOKEN'),

        'base_url' =>
            env('PAGOFACIL_BASE_URL'),

        'callback_url' =>
            env('PAGOFACIL_CALLBACK_URL'),
          'payment_method' =>
          (int) env('PAGOFACIL_PAYMENT_METHOD', 4),
        /*
         * real      = cobra el saldo real del pedido o la cuota.
         * academico = realiza una transacción real por el importe
         *             PAGOFACIL_TEST_AMOUNT y aplica en el sistema
         *             el monto comercial del pedido o cuota.
         */
        'mode' =>
            env('PAGOFACIL_MODE', 'academico'),

        'test_amount' =>
            (float) env('PAGOFACIL_TEST_AMOUNT', 0.01),

        /*
         * Token agregado como query string al callback para
         * autenticar la notificación entrante.
         */
        'callback_token' =>
            env('PAGOFACIL_CALLBACK_TOKEN'),

        /*
         * Mantener ambos en true para validación estricta.
         */
        'require_callback_amount' =>
            env(
                'PAGOFACIL_REQUIRE_CALLBACK_AMOUNT',
                true
            ),

        'require_transaction_id' =>
            env(
                'PAGOFACIL_REQUIRE_TRANSACTION_ID',
                true
            ),

        'paid_status' =>
            (int) env('PAGOFACIL_PAID_STATUS', 2),

        'timeout' =>
            (int) env('PAGOFACIL_TIMEOUT', 20),

        'token_cache_seconds' =>
            (int) env(
                'PAGOFACIL_TOKEN_CACHE_SECONDS',
                600
            ),
    ],

];
