<?php

namespace GradesCom\Bagisto\Listeners;

use GradesCom\Bagisto\Jobs\CancelReviewRequest;
use GradesCom\Bagisto\Jobs\SendReviewRequest;
use GradesCom\Bagisto\Models\ReviewRequest;
use GradesCom\Bagisto\Support\RequestRules;
use GradesCom\Bagisto\Support\Settings;

/**
 * Listens to Bagisto's "sales.order.update-status.after" event.
 *
 * Completed order: queues one review request, when the store owner turned sending on.
 * Refunded (closed) or canceled order: stops a request that has not gone out yet.
 * Never throws: a problem here must not break the order flow.
 */
class OrderStatusChanged
{
    public function __construct(private readonly Settings $settings)
    {
    }

    public function handle(mixed $order): void
    {
        if (!\is_object($order) || !data_get($order, 'id')) {
            return;
        }

        try {
            $status = (string) data_get($order, 'status');

            if ($status === RequestRules::COMPLETED) {
                $this->completed($order);
            } elseif (\in_array($status, RequestRules::STOPPING, true)) {
                $this->stopped((int) data_get($order, 'id'));
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function completed(object $order): void
    {
        if (!$this->settings->sendingEnabled() || $this->settings->businessId() === '') {
            return;
        }

        $orderId = (int) data_get($order, 'id');

        // One request per order, even when the status is set to completed again.
        if (ReviewRequest::query()->where('order_id', $orderId)->exists()) {
            return;
        }

        $customerKey = RequestRules::customerKey($order);
        $contact = RequestRules::contact($order);

        if ($customerKey === '' || (!isset($contact['email']) && !isset($contact['phone']))) {
            $this->log($orderId, $customerKey ?: 'none', RequestRules::SKIPPED, 'No review request: the customer has no email address or phone number.');

            return;
        }

        $window = $this->settings->windowDays();
        $recent = ReviewRequest::query()
            ->where('customer_key', $customerKey)
            ->whereIn('status', RequestRules::COUNTS_FOR_WINDOW)
            ->where('created_at', '>', now()->subDays($window))
            ->exists();

        if ($recent) {
            $this->log($orderId, $customerKey, RequestRules::SKIPPED, "No review request: this customer was already asked in the last {$window} days.");

            return;
        }

        // The row is written at once, so a second order in the same window sees it.
        $row = $this->log($orderId, $customerKey, RequestRules::QUEUED, null);

        if ($row) {
            $job = SendReviewRequest::dispatch($row->id)->afterCommit();
            $this->route($job);
        }
    }

    private function stopped(int $orderId): void
    {
        $row = ReviewRequest::query()->where('order_id', $orderId)->first();

        if (!$row) {
            return;
        }

        if (\in_array($row->status, [RequestRules::QUEUED, RequestRules::RETRY], true)) {
            $row->update(['status' => RequestRules::CANCELLED, 'message' => 'Stopped: the order was refunded or canceled before the request went out.']);
        } elseif ($row->status === RequestRules::SENT && $row->request_id) {
            $this->route(CancelReviewRequest::dispatch($row->id)->afterCommit());
        }
    }

    private function log(int $orderId, string $customerKey, string $status, ?string $message): ?ReviewRequest
    {
        $now = now();

        // insertOrIgnore: when another process logged this order first (unique order_id), nothing happens.
        $inserted = ReviewRequest::query()->insertOrIgnore([
            'order_id'     => $orderId,
            'customer_key' => mb_substr($customerKey, 0, 64),
            'status'       => $status,
            'message'      => $message,
            'attempts'     => 0,
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);

        return $inserted ? ReviewRequest::query()->where('order_id', $orderId)->first() : null;
    }

    private function route(mixed $pending): void
    {
        if (config('grades-bagisto.queue_connection')) {
            $pending->onConnection(config('grades-bagisto.queue_connection'));
        }

        if (config('grades-bagisto.queue')) {
            $pending->onQueue(config('grades-bagisto.queue'));
        }
    }
}
