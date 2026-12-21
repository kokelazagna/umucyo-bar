<?php

/*
 * Super admin step C (D-115): billing records kept by hand. Amounts in RWF; VAT not applicable (D-115).
 * The seller block is printed on invoices; it is business information, not a secret.
 */
return [
    'currency' => 'RWF',

    // D-109: optional set-up and training fee, charged once per organization.
    'setup_fee' => 50000,

    // Default days between the issue date and the due date of a new invoice.
    'due_days' => 14,

    // Invoice numbers: PREFIX-YYYY-0001, sequential per calendar year and prefix. ServeGrid since D-143; before it was UB.
    'number_prefix' => 'SG',

    'vat_note' => 'VAT not applicable.',

    'seller' => [
        'name' => env('BILLING_SELLER_NAME', 'CodeBridge Academy'),
        'address' => env('BILLING_SELLER_ADDRESS', 'Kigali, Rwanda'),
        'phone' => env('BILLING_SELLER_PHONE'),
        'email' => env('BILLING_SELLER_EMAIL'),
        'tin' => env('BILLING_SELLER_TIN'),
    ],
];
