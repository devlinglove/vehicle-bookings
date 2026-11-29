<?php

/**
 * Voucher (bank / manual) payment settings.
 * Replace the placeholder bank details with your real account.
 */
return [
    // How long the customer has to pay and upload a receipt after generating a voucher
    'pay_within_hours'          => 6,

    // Voucher deadline never goes past (departure - this many minutes)
    'departure_cutoff_minutes'  => 60,

    // Refuse voucher payment if there would be less than this many minutes to pay
    'min_minutes_to_pay'        => 30,

    'bank'           => '[YOUR BANK]',
    'account_title'  => '[ACCOUNT TITLE]',
    'iban'           => '[YOUR IBAN]',
    'support_number' => '[SUPPORT NUMBER]',
];
