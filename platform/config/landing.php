<?php

/*
| D-123: the public landing page at `/` (guests only) and self sign-up. Both stay off outside local development
| until the owner publishes them: a guest is then sent to the sign-in page, as before.
*/
return [
    'enabled' => (bool) env('LANDING_PAGE', env('APP_ENV') === 'local'),
    'registration' => (bool) env('LANDING_REGISTRATION', env('APP_ENV') === 'local'),
    // Legal texts with open points are shown on a development computer only. On purpose not a setting of its own.
    'legal_drafts' => env('APP_ENV') === 'local',
    // Approved trial (D-109): plan `trial`, 14 days, 5 users, 1 outlet.
    'trial_days' => 14,
    // Where "Book a demo" goes. Digits with the country code for WhatsApp, e.g. 2507XXXXXXXX. Empty: not shown.
    'whatsapp' => env('LANDING_WHATSAPP'),
    'email' => env('LANDING_EMAIL'),
    // Approved prices in RWF, without VAT (D-109). Group is not shown: it is not sold until branches exist.
    'plans' => [
        'trial' => ['name' => 'Trial', 'for' => 'To try it in your own bar', 'month' => 0, 'year' => 0, 'people' => 5],
        'bar' => ['name' => 'Bar', 'for' => 'For one bar', 'month' => 45000, 'year' => 450000, 'people' => 5],
        'bar_restaurant' => ['name' => 'Bar & Restaurant', 'for' => 'For a bar with a kitchen and a full floor', 'month' => 75000, 'year' => 750000, 'people' => 15],
    ],
];
