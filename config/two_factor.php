<?php

return [
    'issuer' => env('TWO_FACTOR_ISSUER', env('APP_NAME', 'ElectroBusiness')),
    // Administrators must enrol before they can use the admin panel.
    'required' => (bool) env('ADMIN_2FA_REQUIRED', true),
    'digits' => 6,
    'period' => 30,
    'recovery_code_count' => 8,
    'pending_session_key' => 'admin_2fa_pending',
    'verified_session_key' => 'admin_2fa_verified',
];
