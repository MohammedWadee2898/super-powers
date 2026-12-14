<?php

return [

    /*
    |--------------------------------------------------------------------------
    | WhatsApp Number for Subscription Requests
    |--------------------------------------------------------------------------
    |
    | The platform owner's WhatsApp number, in international form without the
    | plus sign or spaces (e.g. 970599000000). The landing page's «تواصل عبر
    | واتساب» key opens a chat with it, prefilled from the request form. Empty
    | hides the key.
    |
    */

    'whatsapp_number' => preg_replace('/\D+/', '', (string) env('LANDING_WHATSAPP_NUMBER', '')),

];
