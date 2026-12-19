<?php

/*
| Company details printed on invoices, salary slips, emails and other documents.
| Edit them in Administration → Settings (saved in the database). The .env values
| below (COMPANY_NAME, COMPANY_ADDRESS, ...) are used only for fields left blank there.
*/

return [
    'name' => env('COMPANY_NAME', 'VR Polymers'),
    // The name printed on bills, when it differs from the name shown in the ERP.
    'legal_name' => env('COMPANY_LEGAL_NAME', ''),
    'msme' => env('COMPANY_MSME', ''),
    'tagline' => env('COMPANY_TAGLINE', ''),
    'description' => env('COMPANY_DESCRIPTION', ''),
    'address' => env('COMPANY_ADDRESS', ''),
    'phone' => env('COMPANY_PHONE', ''),
    'email' => env('COMPANY_EMAIL', ''),
    'website' => env('COMPANY_WEBSITE', ''),
    'gstin' => env('COMPANY_GSTIN', ''),
    'pan' => env('COMPANY_PAN', ''),
    // Our state: a POS bill to a customer in another state is charged IGST instead of CGST + SGST.
    'state' => env('COMPANY_STATE', ''),
    'upi' => env('COMPANY_UPI', ''),
    'invoice_terms' => env('COMPANY_INVOICE_TERMS', ''),
    'invoice_declaration' => env('COMPANY_INVOICE_DECLARATION', 'We declare that this invoice shows the actual price of the goods described and that all particulars are true and correct.'),
    'order_declaration' => env('COMPANY_ORDER_DECLARATION', 'We declare that this invoice shows the actual price of the goods described and that all particulars are true and correct.Rate valid for next 7 days else. Raw material increase whichever happens earliest.'),
    'bank' => [
        'name' => env('COMPANY_BANK_NAME', ''),
        'account_name' => env('COMPANY_BANK_ACCOUNT_NAME', ''),
        'account_number' => env('COMPANY_BANK_ACCOUNT_NUMBER', ''),
        'ifsc' => env('COMPANY_BANK_IFSC', ''),
        'branch' => env('COMPANY_BANK_BRANCH', ''),
        'swift' => env('COMPANY_BANK_SWIFT', ''),
    ],
    // Paths on the public disk, set by uploading on the Settings page.
    'logo' => null,
    'favicon' => null,
];
