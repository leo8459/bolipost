<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'tracking_sqlserver' => [
        'base_url' => env('TRACKING_SQLSERVER_BASE_URL', env('TRACKING_API_URL')),
        'paquetes_url' => env('TRACKING_SQLSERVER_PAQUETES_URL', 'http://172.65.10.55:8103/api/tracking/paquetes'),
        'eventos_batch_url' => env('TRACKING_SQLSERVER_EVENTOS_BATCH_URL', ''),
        'eventos_todos_url' => env('TRACKING_SQLSERVER_EVENTOS_TODOS_URL', 'http://172.65.10.55:8103/api/tracking/eventos-todos'),
        'token' => env('TRACKING_SQLSERVER_TOKEN', env('TRACKING_API_TOKEN')),
        'fallback_base_url' => env('TRACKING_API_URL'),
        'fallback_token' => env('TRACKING_API_TOKEN'),
        'timeout' => (int) env('TRACKING_SQLSERVER_TIMEOUT', 15),
        'ssl_verify' => env('TRACKING_SQLSERVER_SSL_VERIFY', false),
    ],

    'sitra_ips' => [
        'base_url' => env('SITRA_IPS_BASE_URL', 'http://127.0.0.1:9000'),
        'token' => env('SITRA_IPS_TOKEN', env('TRACKING_SQLSERVER_TOKEN', env('TRACKING_API_TOKEN'))),
        'timeout' => (int) env('SITRA_IPS_TIMEOUT', env('TRACKING_SQLSERVER_TIMEOUT', 15)),
        'read_timeout' => (int) env('SITRA_IPS_READ_TIMEOUT', 60),
        'ssl_verify' => (bool) env('SITRA_IPS_SSL_VERIFY', false),
        'office_regional_by_fcd' => [
            'BOLPBA' => 'LA PAZ',
            'BOSRZA' => 'SANTA CRUZ',
        ],
    ],

    'api_integracion' => [
        // Full endpoint prefix, for example https://api.example.bo/api/v1/public/tracking
        'public_tracking_url' => env('API_INTEGRACION_PUBLIC_TRACKING_URL', ''),
        'timeout' => (int) env('API_INTEGRACION_TIMEOUT', 5),
        'ssl_verify' => (bool) env('API_INTEGRACION_SSL_VERIFY', true),
    ],

    'paquetes_ordinarios_api' => [
        'base_url' => env('PAQUETES_ORDINARIOS_API_BASE_URL', 'https://admin.correos.gob.bo:8101/api'),
        'token' => env('PAQUETES_ORDINARIOS_API_TOKEN'),
        'timeout' => (int) env('PAQUETES_ORDINARIOS_API_TIMEOUT', 10),
        'ssl_verify' => (bool) env('PAQUETES_ORDINARIOS_API_SSL_VERIFY', false),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'facturacion_bridge' => [
        'base_url' => env('FACTURACION_BRIDGE_BASE_URL'),
        'token' => env('FACTURACION_BRIDGE_TOKEN'),
        'qr_assignments_token' => env('FACTURACION_QR_ASSIGNMENTS_TOKEN'),
        'sefe_public_base_url' => env('FACTURACION_BRIDGE_SEFE_PUBLIC_BASE_URL', 'https://sefe.agetic.gob.bo'),
        'nit_emisor' => env('FACTURACION_BRIDGE_NIT_EMISOR'),
        'fallback_email' => env('FACTURACION_BRIDGE_FALLBACK_EMAIL', 'sincorreo@agbc.bo'),
        'metodo_pago' => env('FACTURACION_BRIDGE_METODO_PAGO', 1),
        'formato_factura' => env('FACTURACION_BRIDGE_FORMATO_FACTURA', 'rollo'),
        'documento_sector' => env('FACTURACION_BRIDGE_DOCUMENTO_SECTOR', 1),
        'timeout' => env('FACTURACION_BRIDGE_TIMEOUT', 30),
        'connect_timeout' => env('FACTURACION_BRIDGE_CONNECT_TIMEOUT', 5),
        'ssl_verify' => env('FACTURACION_BRIDGE_SSL_VERIFY', true),
    ],

    'facturacion_reports' => [
        'base_url' => env('FACTURACION_BRIDGE_BASE_URL', 'https://safe.correos.gob.bo/api/factura-venta'),
        'token' => env('FACTURACION_BRIDGE_TOKEN'),
        'timeout' => env('FACTURACION_BRIDGE_TIMEOUT', 30),
        'connect_timeout' => env('FACTURACION_BRIDGE_CONNECT_TIMEOUT', 5),
        'ssl_verify' => env('FACTURACION_REPORTS_SSL_VERIFY', env('FACTURACION_BRIDGE_SSL_VERIFY', true)),
        'cache_active_seconds' => env('FACTURACION_REPORTS_CACHE_ACTIVE_SECONDS', 900),
        'cache_closed_seconds' => env('FACTURACION_REPORTS_CACHE_CLOSED_SECONDS', 86400),
        'summary_concurrency' => env('FACTURACION_REPORTS_SUMMARY_CONCURRENCY', 6),
    ],

    'whatsapp_alerts' => [
        'enabled' => (bool) env('WHATSAPP_ALERTS_ENABLED', false),
        'webhook_url' => env('WHATSAPP_ALERTS_WEBHOOK_URL'),
        'webhook_token' => env('WHATSAPP_ALERTS_WEBHOOK_TOKEN'),
        'recipients' => array_values(array_filter(array_map(
            static fn ($item) => trim((string) $item),
            explode(',', (string) env('WHATSAPP_ALERTS_RECIPIENTS', ''))
        ))),
        'timeout_seconds' => (int) env('WHATSAPP_ALERTS_TIMEOUT_SECONDS', 12),
        'min_interval_minutes' => (int) env('WHATSAPP_ALERTS_MIN_INTERVAL_MINUTES', 10),
    ],

];
