<?php

namespace App\Support;

final class SafeRedirect
{
    /**
     * Accept only same-site relative paths. Browsers treat "/\host" and
     * "//host" as protocol-relative URLs, and control characters can be
     * stripped by the browser, so both are refused.
     */
    public static function localPath(mixed $value): ?string
    {
        if (!is_string($value) || $value === '' || strlen($value) > 2048) {
            return null;
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $value)) {
            return null;
        }

        return preg_match('#^/(?![/\\\\])#', $value) ? $value : null;
    }
}
