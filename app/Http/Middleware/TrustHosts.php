<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustHosts as Middleware;

class TrustHosts extends Middleware
{
    /**
     * Get the host patterns that should be trusted.
     *
     * Requests with any other Host header are refused (400), so links built
     * from the request (for example password reset e-mails) cannot point to
     * a host chosen by the client. Extra hosts: TRUSTED_HOSTS=a.hu,b.hu
     *
     * @return array<int, string|null>
     */
    public function hosts()
    {
        $extra = array_filter(array_map('trim', explode(',', (string) config('app.trusted_hosts', ''))));

        return [
            $this->allSubdomainsOfApplicationUrl(),
            ...array_map(fn (string $host) => '^'.preg_quote($host, '/').'$', $extra),
        ];
    }
}
