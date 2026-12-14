<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<Throwable>>
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Context attached to every reported exception (the trace is logged by Laravel itself).
     * Never includes request input, so passwords and tokens cannot leak.
     */
    protected function context()
    {
        $context = [];

        try {
            $context = array_filter(parent::context(), fn ($value) => $value !== null);
            $request = app()->bound('request') ? request() : null;
            if ($request && !app()->runningInConsole()) {
                $context += array_filter([
                    'request_id' => $request->attributes->get('request_id'),
                    'route' => $request->route()?->getName(),
                    'method' => $request->method(),
                    'path' => '/'.ltrim($request->path(), '/'),
                    'referer_path' => parse_url((string) $request->headers->get('referer'), PHP_URL_PATH) ?: null,
                ]);
            }
            if (app()->runningInConsole()) {
                $context['command'] = implode(' ', array_slice($_SERVER['argv'] ?? [], 0, 3));
            }
        } catch (Throwable) {
            // Reporting must never fail because of missing context.
        }

        return $context;
    }

}
