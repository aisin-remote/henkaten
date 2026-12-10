<?php

use Illuminate\Support\Str;

$whatsappGroups = [];
foreach (['MA', 'DC', 'ELC', 'BODY'] as $origin) {
    $originId = trim((string) env('ORIGIN_'.$origin));
    $groupId = trim((string) env('GROUP_ID_'.$origin));
    if ($originId !== '' && $groupId !== '') {
        $whatsappGroups[$originId] = Str::finish($groupId, '@g.us');
    }
}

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

    'whatsapp' => [
        'url' => env('WHATSAPP_API_URL'),
        'api_key' => env('WHATSAPP_API_KEY'),
        'daily_at' => env('WHATSAPP_DAILY_AT', '07:30'),
        'groups' => $whatsappGroups,
    ],

];
