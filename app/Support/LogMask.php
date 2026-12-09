<?php

namespace App\Support;

final class LogMask
{
    /** j***@example.com: enough to tell recipients apart without logging the address. */
    public static function email(?string $email): ?string
    {
        if ($email === null || !str_contains($email, '@')) {
            return $email === null ? null : '***';
        }

        [$local, $domain] = explode('@', $email, 2);

        return mb_substr($local, 0, 1).'***@'.$domain;
    }
}
