<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | The load balancers or CDN (Cloudflare, say) in front of the site, by
    | address or range, comma separated, or "*" for whichever one connects.
    | Behind them the request's own scheme and address are those the proxy
    | forwards, so HTTPS is recognised (HSTS, secure links) and each visitor
    | keeps their own sign-in and request limits instead of sharing the
    | proxy's. Laravel Cloud's proxy is trusted without this. Leave empty
    | when nothing stands in front of the web server.
    |
    */

    'proxies' => env('TRUSTED_PROXIES'),

];
