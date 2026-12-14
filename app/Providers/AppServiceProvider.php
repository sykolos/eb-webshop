<?php

namespace App\Providers;

use App\Support\QueryStats;
use App\Support\LogMask;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // Scoped: reset for every request and every queued job.
        $this->app->scoped(QueryStats::class);
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        $this->app['events']->listen(
            \Illuminate\Mail\Events\MessageSending::class,
            \App\Listeners\RedirectStagingMail::class
        );
        Schema::defaultStringLength(191);
         Paginator::useBootstrap();

        $this->registerDiagnosticLogging();
    }

    private function registerDiagnosticLogging(): void
    {
        DB::listen(function (QueryExecuted $query) {
            app(QueryStats::class)->record((float) $query->time);

            if ($query->time >= (int) config('observability.slow_query_ms', 300)) {
                // SQL text only: bindings can hold personal data.
                Log::channel('performance')->warning('Slow query.', [
                    'duration_ms' => (int) round($query->time),
                    'connection' => $query->connectionName,
                    'sql' => mb_substr($query->sql, 0, 2000),
                ]);
            }
        });

        Event::listen(Authenticated::class, function (Authenticated $event) {
            Log::shareContext(['user_id' => $event->user->getAuthIdentifier()]);
        });

        Event::listen(MessageSent::class, function (MessageSent $event) {
            $message = $event->message;
            Log::info('Mail sent.', [
                'subject' => mb_substr((string) $message->getSubject(), 0, 150),
                'to' => array_map(fn ($address) => LogMask::email($address->getAddress()), $message->getTo()),
                'mailer' => $event->data['mailer'] ?? null,
                'message_id' => $event->sent?->getMessageId(),
            ]);
        });

        Event::listen(JobFailed::class, function (JobFailed $event) {
            Log::error('Queued job failed.', [
                'job' => $event->job->resolveName(),
                'queue' => $event->job->getQueue(),
                'attempts' => $event->job->attempts(),
                'exception' => $event->exception::class,
                'message' => mb_substr($event->exception->getMessage(), 0, 500),
            ]);
        });
    }
}
