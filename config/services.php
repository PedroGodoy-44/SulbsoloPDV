<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have a
    | conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env( 'MAILGUN_DOMAIN' ),
        'secret' => env( 'MAILGUN_SECRET' ),
        'endpoint' => env( 'MAILGUN_ENDPOINT', 'api.mailgun.net' ),
    ],

    'postmark' => [
        'token' => env( 'POSTMARK_TOKEN' ),
    ],

    'ses' => [
        'key' => env( 'AWS_ACCESS_KEY_ID' ),
        'secret' => env( 'AWS_SECRET_ACCESS_KEY' ),
        'region' => env( 'AWS_DEFAULT_REGION', 'us-east-1' ),
    ],

    'translator' => [
        'endpoint' => env( 'TRANSLATOR_ENDPOINT' ),
    ],

    'ollama' => [
        'endpoint' => env( 'OLLAMA_ENDPOINT', 'http://127.0.0.1:11434' ),
        'model' => env( 'OLLAMA_MODEL' ),
        'timeout' => env( 'OLLAMA_TIMEOUT', 120 ),
    ],

    'mais_delivery' => [
        'endpoint' => env( 'MAIS_DELIVERY_ENDPOINT' ),
        'access_token' => env( 'MAIS_DELIVERY_ACCESS_TOKEN' ),
        'basic_auth' => env( 'MAIS_DELIVERY_BASIC_AUTH' ),
        'sandbox' => env( 'MAIS_DELIVERY_SANDBOX', true ),
        'company_id' => env( 'MAIS_DELIVERY_COMPANY_ID', 0 ),
        'restaurant_id' => env( 'MAIS_DELIVERY_RESTAURANT_ID', 0 ),
        'origin_id' => env( 'MAIS_DELIVERY_ORIGIN_ID', 11 ),
        'timeout' => env( 'MAIS_DELIVERY_TIMEOUT', 15 ),
        'production_enabled' => env(
            'MAIS_DELIVERY_PRODUCTION_ENABLED',
            false
        ),
        'production_access_token' => env(
            'MAIS_DELIVERY_PRODUCTION_ACCESS_TOKEN'
        ),
        'production_basic_auth' => env(
            'MAIS_DELIVERY_PRODUCTION_BASIC_AUTH'
        ),
        'production_company_id' => env(
            'MAIS_DELIVERY_PRODUCTION_COMPANY_ID',
            0
        ),
        'production_restaurant_id' => env(
            'MAIS_DELIVERY_PRODUCTION_RESTAURANT_ID',
            0
        ),
        'production_stock_sync_enabled' => env(
            'MAIS_DELIVERY_PRODUCTION_STOCK_SYNC_ENABLED',
            false
        ),
    ],

];
