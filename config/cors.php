<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS)
    |--------------------------------------------------------------------------
    |
    | No other website may call the API from a browser. The company's web app
    | (/app) is served from the company's own address, so it is same-origin,
    | and the native app sends no Origin at all; neither needs CORS. Origins
    | that must be allowed (an Expo web preview during development, say) go
    | in CORS_ALLOWED_ORIGINS, comma separated.
    |
    */

    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,

];
