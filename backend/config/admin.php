<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Seeded admin accounts
    |--------------------------------------------------------------------------
    |
    | Values are read from .env at config load time. Prefer config('admin.*')
    | in seeders/code — never env() directly — so config:cache stays correct.
    |
    */

    'name' => env('ADMIN_NAME', 'Master Admin'),

    'password' => env('ADMIN_PASSWORD'),

    'master_email' => env('MASTER_ADMIN_EMAIL', 'admin@kibehosanctuary.org'),

    /*
    | Optional second admin (legacy ADMIN_EMAIL). Leave empty to skip.
    */
    'email' => env('ADMIN_EMAIL'),

];
