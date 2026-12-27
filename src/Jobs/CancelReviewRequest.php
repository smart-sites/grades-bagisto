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
 * Asks Grades.com to stop a request that is still waiting (the order was refunded or canceled).
 */
class CancelReviewRequest implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $requestRowId)
    {
    }

    public function handle(Settings $settings): void
    {
        $row = ReviewRequest::query()->find($this->requestRowId);

        if (!$row || $row->status !== RequestRules::SENT || !$row->request_id) {
            return;
        }

        $client = new GradesClient($settings->apiKey(), (string) config('grades-bagisto.api_base'));

        try {
            $client->cancelReviewRequest($settings->businessId(), $row->request_id);
        } catch (GradesError $error) {
            $row->update([
                'message' => $error->status === 409
                    ? 'The review request was already sent, so it could not be stopped.'
                    : mb_substr('The review request could not be stopped: ' . $error->getMessage(), 0, 1000),
            ]);

            return;
        }

        $row->update(['status' => RequestRules::CANCELLED, 'message' => 'Stopped: the order was refunded or canceled.']);
    }
}
