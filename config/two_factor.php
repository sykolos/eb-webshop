<?php

return [
    'issuer' => env('TWO_FACTOR_ISSUER', env('APP_NAME', 'ElectroBusiness')),
    // Master switch (2026-12-14 user decision): 2FA is off until it is agreed.
    // With false there is no challenge and no enrolment prompt, even for users
    // who already enrolled; their stored secrets stay in the database.
    'enabled' => (bool) env('ADMIN_2FA_ENABLED', false),
    // Only with enabled=true: administrators must enrol before using the admin panel.
    'required' => (bool) env('ADMIN_2FA_REQUIRED', true),
    'digits' => 6,
    'period' => 30,
    'recovery_code_count' => 8,
    'pending_session_key' => 'admin_2fa_pending',
    'verified_session_key' => 'admin_2fa_verified',
];
