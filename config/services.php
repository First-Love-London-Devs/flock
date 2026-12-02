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

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    /*
     * BENMP feed for Poimen: a read-only, server-to-server pull of this
     * tenant's BENMP registrations (see BenmpFeedController). Off unless the
     * token is set. The token lives only in the env on Flock and Poimen.
     * BENMP_FEED_TENANT pins it to one tenant id (go-church in live).
     */
    'benmp_feed' => [
        'token' => env('BENMP_FEED_TOKEN'),
        'tenant' => env('BENMP_FEED_TENANT'),
    ],

];
