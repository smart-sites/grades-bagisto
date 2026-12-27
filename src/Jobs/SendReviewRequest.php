<?php

namespace GradesCom\Bagisto\Jobs;

use GradesCom\Bagisto\Client\GradesClient;
use GradesCom\Bagisto\Client\GradesError;
use GradesCom\Bagisto\Models\ReviewRequest;
use GradesCom\Bagisto\Support\RequestRules;
use GradesCom\Bagisto\Support\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Asks Grades.com to send the review request of one row. The payload is the row ID only:
 * the order is read again here, so no email address or phone number sits in the queue.
 */
class SendReviewRequest implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** Retries are scheduled by the extension (hourly, three attempts at most), not by the queue. */
    public int $tries = 1;

    public function __construct(public readonly int $requestRowId)
    {
    }

    public function handle(Settings $settings): void
    {
        $row = ReviewRequest::query()->find($this->requestRowId);

        if (!$row || !\in_array($row->status, [RequestRules::QUEUED, RequestRules::RETRY], true)) {
            return;
        }

        if (!$settings->sendingEnabled()) {
            $this->finish($row, RequestRules::SKIPPED, 'No review request: sending was turned off before it went out.');

            return;
        }

        $business = $settings->businessId();

        if ($business === '') {
            $this->finish($row, RequestRules::FAILED, 'No review request: add a valid Business ID in Configure > Grades.com Reviews.');

            return;
        }

        $modelClass = (string) config('grades-bagisto.order_model');
        $order = class_exists($modelClass) ? $modelClass::query()->find($row->order_id) : null;

        if (!$order) {
            $this->finish($row, RequestRules::SKIPPED, 'No review request: the order no longer exists.');

            return;
        }

        if (\in_array((string) data_get($order, 'status'), RequestRules::STOPPING, true)) {
            $this->finish($row, RequestRules::SKIPPED, 'No review request: the order was refunded or canceled before it went out.');

            return;
        }

        $contact = RequestRules::contact($order);

        if (!isset($contact['email']) && !isset($contact['phone'])) {
            $this->finish($row, RequestRules::SKIPPED, 'No review request: the customer has no email address or phone number.');

            return;
        }

        $body = RequestRules::body($contact, $row->customer_key, $row->order_id, $settings->delayHours());
        $client = new GradesClient($settings->apiKey(), (string) config('grades-bagisto.api_base'));

        try {
            $result = $client->sendReviewRequest($business, $body);
        } catch (GradesError $error) {
            [$status, $message] = RequestRules::refused($error, $row->attempts + 1);
            // A RETRY row is sent again by the hourly schedule (see GradesServiceProvider), also on the sync queue.
            $this->finish($row, $status, $message);

            return;
        }

        [$status, $requestId, $message] = RequestRules::accepted($result);
        $this->finish($row, $status, $message, $requestId);
    }

    private function finish(ReviewRequest $row, string $status, string $message, ?string $requestId = null): void
    {
        $row->update([
            'status'     => $status,
            'message'    => mb_substr($message, 0, 1000),
            'request_id' => $requestId ?? $row->request_id,
            'attempts'   => $row->attempts + 1,
        ]);
    }
}
