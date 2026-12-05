<?php

use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

return [

    /*
    |--------------------------------------------------------------------------
    | Stateful domains
    |--------------------------------------------------------------------------
    |
    | The API is consumed by integrations (ERPs, spreadsheets, scripts), never by
    | a first-party SPA, so no domain gets cookie-based authentication.
    |
    */

    'stateful' => [],

    /*
    |--------------------------------------------------------------------------
    | Session guards
    |--------------------------------------------------------------------------
    |
    | Empty on purpose: a browser session never authenticates an API call. Every
    | request to /api must carry a personal access token.
    |
    */

    'guard' => [],

    /*
    |--------------------------------------------------------------------------
    | Expiration
    |--------------------------------------------------------------------------
    |
    | Tokens carry their own expiry, chosen by the owner when issuing them
    | (personal_access_tokens.expires_at). No global limit on top of that.
    |
    */

    'expiration' => null,

    /*
    |--------------------------------------------------------------------------
    | Token prefix
    |--------------------------------------------------------------------------
    |
    | Lets secret scanners (GitHub, GitGuardian) recognise a leaked token.
    |
    */

    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', 'sg_'),

    'middleware' => [
        'authenticate_session' => AuthenticateSession::class,
        'encrypt_cookies' => EncryptCookies::class,
        'validate_csrf_token' => ValidateCsrfToken::class,
    ],

];
