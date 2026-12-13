<?php

namespace App\Services;

use App\Jobs\SendOrderNotifications;
use App\Jobs\SendOrderStatusNotification;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\Log;
use Throwable;

class OrderNotificationService
{
    public function __construct(private readonly AutomationRuleService $automations)
    {
    }

    public function dispatch(Order $order): void
    {
        $this->safely(new SendOrderNotifications($order->getKey()), $order, 'order_placed');
    }

    public function dispatchStatusChanged(Order $order, OrderStatusHistory $history): void
    {
        if ($this->automations->isEnabled('order_status_changed')) {
            $order->loadMissing('user');
            if ($order->user) {
                $this->automations->dispatchEvent('order_status_changed', $order->user, [
                    'order_id' => $order->id,
                    'history_id' => $history->id,
                    'status' => $history->to_status,
                ]);
            }
            return;
        }
        $this->safely((new SendOrderStatusNotification($order->getKey(), $history->getKey()))->afterCommit(), $order, 'status_changed');
    }

    /**
     * With the sync queue (staging, shared hosting) the job runs inside the request.
     * A mail server outage must not turn a saved order into an error page: the
     * failure is already stored on the delivery row and logged here.
     */
    private function safely(object $job, Order $order, string $type): void
    {
        try {
            app(Dispatcher::class)->dispatch($job);
        } catch (Throwable $exception) {
            Log::error('Order notification could not be sent; the order itself is saved.', [
                'order_id' => $order->getKey(),
                'type' => $type,
                'exception' => $exception::class,
                'message' => mb_substr($exception->getMessage(), 0, 500),
            ]);
        }
    }
}
