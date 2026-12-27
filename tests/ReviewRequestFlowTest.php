<?php

namespace GradesCom\Bagisto\Tests;

use GradesCom\Bagisto\GradesServiceProvider;
use GradesCom\Bagisto\Jobs\SendReviewRequest;
use GradesCom\Bagisto\Models\ReviewRequest;
use GradesCom\Bagisto\Support\RequestRules;
use GradesCom\Bagisto\Support\Settings;
use GradesCom\Bagisto\Tests\Fixtures\TestOrder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

class ReviewRequestFlowTest extends TestCase
{
    private const SEND_URL = self::API . '/companies/' . self::BUSINESS . '/review-requests';

    private function complete(TestOrder $order): void
    {
        $order->status = 'completed';
        $order->save();
        Event::dispatch('sales.order.update-status.after', $order);
    }

    public function testNothingHappensWhileSendingIsOff(): void
    {
        Http::fake();
        $this->setConfig(Settings::API_KEY, self::KEY);
        $this->setConfig(Settings::BUSINESS_ID, self::BUSINESS);

        $this->complete($this->order());

        $this->assertSame(0, ReviewRequest::query()->count());
        Http::assertNothingSent();
    }

    public function testOtherStatusesDoNotSend(): void
    {
        Http::fake();
        $this->turnOn();

        Event::dispatch('sales.order.update-status.after', $this->order(['status' => 'processing']));

        $this->assertSame(0, ReviewRequest::query()->count());
        Http::assertNothingSent();
    }

    public function testACompletedOrderQueuesOneJobAfterCommit(): void
    {
        Queue::fake();
        $this->turnOn();
        $order = $this->order();

        $this->complete($order);
        $this->complete($order); // completed again: still one request for the order

        Queue::assertPushed(SendReviewRequest::class, 1);
        $row = ReviewRequest::query()->sole();
        $this->assertSame(RequestRules::QUEUED, $row->status);
        $this->assertSame('customer:7', $row->customer_key);
    }

    public function testTheRequestSentToGradesHasOnlyTheContactAndTheReferences(): void
    {
        Http::fake([self::SEND_URL => Http::response(['data' => ['id' => 'c4d5e6f7-1a2b-4c3d-8e9f-0a1b2c3d4e5f', 'status' => 'scheduled']], 202)]);
        $this->turnOn();
        $this->setConfig(Settings::DELAY_HOURS, '2');
        $order = $this->order();

        $this->complete($order);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r): bool => $r->url() === self::SEND_URL && $r->data() === [
            'contact' => [
                'name'        => 'Pat Lee',
                'email'       => 'pat@example.com',
                'phone'       => '+1 212 555 0100',
                'external_id' => 'bagisto:customer:7',
            ],
            'external_ref'  => 'bagisto:order:' . $order->id,
            'delay_minutes' => 120,
        ]);

        $row = ReviewRequest::query()->sole();
        $this->assertSame(RequestRules::SENT, $row->status);
        $this->assertSame('c4d5e6f7-1a2b-4c3d-8e9f-0a1b2c3d4e5f', $row->request_id);
        $this->assertSame('Review request queued at Grades.com. Status: scheduled.', $row->message);

        // Nothing personal is stored by the extension.
        $stored = json_encode(ReviewRequest::query()->first()->toArray());
        $this->assertStringNotContainsString('pat@example.com', $stored);
        $this->assertStringNotContainsString('555', $stored);
    }

    public function testAGuestIsKeyedByAHashOfTheEmail(): void
    {
        Http::fake([self::SEND_URL => Http::response(['data' => ['id' => 'c4d5e6f7-1a2b-4c3d-8e9f-0a1b2c3d4e5f']], 202)]);
        $this->turnOn();

        $this->complete($this->order(['customer_id' => null, 'is_guest' => true, 'customer_email' => 'Guest@Example.com', 'billing_phone' => null]));

        $key = ReviewRequest::query()->sole()->customer_key;
        $this->assertSame('guest:' . substr(hash('sha256', 'guest@example.com'), 0, 40), $key);
        Http::assertSent(fn (Request $r): bool => $r['contact']['external_id'] === 'bagisto:' . $key && !isset($r['contact']['phone']));
    }

    public function testACustomerWithoutEmailOrPhoneIsSkipped(): void
    {
        Http::fake();
        $this->turnOn();

        $this->complete($this->order(['customer_email' => 'not an email', 'billing_phone' => '12']));

        $row = ReviewRequest::query()->sole();
        $this->assertSame(RequestRules::SKIPPED, $row->status);
        Http::assertNothingSent();
    }

    public function testTheSameCustomerIsAskedOnceWithinTheWindow(): void
    {
        Http::fake([self::SEND_URL => Http::response(['data' => ['id' => 'c4d5e6f7-1a2b-4c3d-8e9f-0a1b2c3d4e5f']], 202)]);
        $this->turnOn();
        $this->setConfig(Settings::WINDOW_DAYS, '30');

        $this->complete($this->order());
        $this->complete($this->order());

        Http::assertSentCount(1);
        $this->assertSame([RequestRules::SENT, RequestRules::SKIPPED], ReviewRequest::query()->orderBy('id')->pluck('status')->all());
        $this->assertStringContainsString('last 30 days', ReviewRequest::query()->orderByDesc('id')->first()->message);

        // After the window the customer can be asked again.
        ReviewRequest::query()->where('status', RequestRules::SENT)->update(['created_at' => now()->subDays(31)]);
        $this->complete($this->order());
        Http::assertSentCount(2);
    }

    public function testARefusalIsFinalAndDoesNotCountForTheWindow(): void
    {
        Http::fake([self::SEND_URL => Http::sequence()
            ->push(['type' => 'about:blank', 'title' => 'Conflict', 'status' => 409, 'detail' => 'This contact opted out.'], 409)
            ->push(['data' => ['id' => 'c4d5e6f7-1a2b-4c3d-8e9f-0a1b2c3d4e5f']], 202)]);
        $this->turnOn();

        $this->complete($this->order());
        $this->assertSame(RequestRules::NOT_SENT, ReviewRequest::query()->sole()->status);
        $this->assertStringContainsString('opted out', ReviewRequest::query()->sole()->message);

        $this->complete($this->order());
        $this->assertSame(RequestRules::SENT, ReviewRequest::query()->orderByDesc('id')->first()->status);
    }

    public function testServerErrorsAreTriedAgainHourlyThreeTimesAtMost(): void
    {
        Http::fake([self::SEND_URL => Http::response(['title' => 'Unavailable'], 503)]);
        $this->turnOn();

        $this->complete($this->order());
        $row = ReviewRequest::query()->sole();
        $this->assertSame(RequestRules::RETRY, $row->status);

        // Too soon: the hourly retry leaves it alone.
        GradesServiceProvider::retryWaiting();
        Http::assertSentCount(1);

        ReviewRequest::query()->update(['updated_at' => now()->subHour()]);
        GradesServiceProvider::retryWaiting();
        $this->assertSame(RequestRules::RETRY, $row->fresh()->status);

        ReviewRequest::query()->update(['updated_at' => now()->subHour()]);
        GradesServiceProvider::retryWaiting();
        $this->assertSame(RequestRules::FAILED, $row->fresh()->status);
        $this->assertSame(3, $row->fresh()->attempts);

        ReviewRequest::query()->update(['updated_at' => now()->subHour()]);
        GradesServiceProvider::retryWaiting();
        Http::assertSentCount(3);
    }

    public function testTurningSendingOffBeforeTheJobRunsSkipsIt(): void
    {
        Queue::fake();
        Http::fake();
        $this->turnOn();
        $this->complete($this->order());

        $this->setConfig(Settings::ENABLED, '0');
        (new SendReviewRequest(ReviewRequest::query()->sole()->id))->handle(app(Settings::class));

        $this->assertSame(RequestRules::SKIPPED, ReviewRequest::query()->sole()->status);
        Http::assertNothingSent();
    }

    public function testARefundStopsAWaitingRequestAtGrades(): void
    {
        $requestId = 'c4d5e6f7-1a2b-4c3d-8e9f-0a1b2c3d4e5f';
        Http::fake([
            self::SEND_URL                                  => Http::response(['data' => ['id' => $requestId]], 202),
            self::SEND_URL . '/' . $requestId . '/cancel' => Http::response(['data' => ['id' => $requestId, 'status' => 'cancelled']]),
        ]);
        $this->turnOn();
        $order = $this->order();
        $this->complete($order);

        $order->status = 'closed';
        $order->save();
        Event::dispatch('sales.order.update-status.after', $order);

        Http::assertSent(fn (Request $r): bool => $r->url() === self::SEND_URL . '/' . $requestId . '/cancel' && $r->method() === 'POST');
        $this->assertSame(RequestRules::CANCELLED, ReviewRequest::query()->sole()->status);
    }

    public function testAProblemNeverBreaksTheOrderFlow(): void
    {
        $this->turnOn();
        $this->app['config']->set('grades-bagisto.order_model', 'Missing\\Model');
        Http::fake();

        Event::dispatch('sales.order.update-status.after', $this->order());
        Event::dispatch('sales.order.update-status.after', 'not an order');

        $this->assertSame(RequestRules::SKIPPED, ReviewRequest::query()->sole()->status);
    }

    public function testOldRowsArePruned(): void
    {
        ReviewRequest::query()->insert([
            ['order_id' => 1, 'customer_key' => 'customer:1', 'status' => 'sent', 'attempts' => 1, 'created_at' => now()->subDays(400), 'updated_at' => now()],
            ['order_id' => 2, 'customer_key' => 'customer:2', 'status' => 'sent', 'attempts' => 1, 'created_at' => now()->subDays(10), 'updated_at' => now()],
        ]);

        GradesServiceProvider::prune();

        $this->assertSame([2], ReviewRequest::query()->pluck('order_id')->all());
    }
}
