<?php

namespace App\Http\Middleware;

use App\Support\QueryStats;
use Closure;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class RequestContext
{
    public function handle($request, Closure $next)
    {
        $incoming = (string) $request->header('X-Request-Id', '');
        // Only accept a sane client-supplied id, so log lines cannot be forged.
        $requestId = preg_match('/^[A-Za-z0-9._-]{8,64}$/', $incoming) ? $incoming : (string) Str::uuid();
        $request->attributes->set('request_id', $requestId);

        Log::shareContext([
            'request_id' => $requestId,
            'method' => $request->method(),
            'path' => '/'.ltrim($request->path(), '/'),
        ]);

        $started = microtime(true);
        $response = $next($request);
        $response->headers->set('X-Request-Id', $requestId);

        $this->logPerformance($request, $response->getStatusCode(), (microtime(true) - $started) * 1000);

        return $response;
    }

    private function logPerformance($request, int $status, float $durationMs): void
    {
        $stats = app(QueryStats::class);
        $slow = $durationMs >= (int) config('observability.slow_request_ms', 1500);
        $chatty = $stats->count >= (int) config('observability.query_count_warning', 120);

        if (!$slow && !$chatty) {
            return;
        }

        Log::channel('performance')->warning($slow ? 'Slow request.' : 'High query count.', [
            'route' => optional($request->route())->getName(),
            'status' => $status,
            'duration_ms' => (int) round($durationMs),
            'queries' => $stats->count,
            'query_ms' => (int) round($stats->totalMs),
            'user_id' => $request->user()?->id,
        ]);
    }
}
