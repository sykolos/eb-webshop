<?php

return [
    'company' => [
        'name' => 'Electro Business Kft.',
        'tagline' => 'Villanyszerelési eszközök kis- és nagykereskedelme.',
        // 2026-12-09: a felhasználó által megerősített telephely.
        'address' => '2600 Vác, Naszály út 18',
        'email' => 'info@electrobusiness.hu',
        'secondary_email' => 'electrobusiness2000@gmail.com',
        'phones' => ['+36 20 292 3769', '+36 30 350 8644'],
        'phone_contacts' => [
            'Szuchánszki Benett' => '+36 30 350 8644',
            'Gimesi Patrik' => '+36 20 292 3769',
            'Frick Dániel' => '+36 20 418 2904',
        ],
        'billing_phone' => '+36 20 480 0208',
        'opening_hours' => 'H-P: 7:00-17:00',
    ],
    // D11 (2026-12-09): a mérés egyelőre kimarad, később bővíthető. Kikapcsolva nincs
    // hozzájárulási sáv és nem rögzítünk aktivitási eseményt.
    'analytics_enabled' => (bool) env('ANALYTICS_ENABLED', false),
    'content_version' => 'M14.1',
    // Egyszeri „Megújultunk” ablak minden látogatónak. A verzió a böngészőben
    // tárolt kulcs része: új verzióval mindenki újra látja egyszer.
    'welcome_notice' => [
        'enabled' => (bool) env('WELCOME_NOTICE_ENABLED', true),
        'version' => (string) env('WELCOME_NOTICE_VERSION', '2026-12'),
    ],
    'catalog' => [
        'path' => 'files/catalogus.pdf',
        'name' => 'Electro Business katalógus.pdf',
        'language' => 'HU',
        'published_at' => null,
    ],
];
