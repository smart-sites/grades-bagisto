<?php

namespace GradesCom\Bagisto\Tests;

use GradesCom\Bagisto\Client\GradesClient;
use GradesCom\Bagisto\Client\GradesError;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

class ClientTest extends TestCase
{
    private function client(string $key = self::KEY): GradesClient
    {
        return new GradesClient($key, self::API);
    }

    public function testListBusinessesSendsTheKeyOnlyInTheAuthorizationHeader(): void
    {
        Http::fake([self::API . '/companies*' => Http::response(['data' => [['uuid' => self::BUSINESS, 'name' => 'Acme Shop']]])]);

        $this->assertSame('Acme Shop', $this->client()->listBusinesses()[0]['name']);

        Http::assertSent(function (Request $request): bool {
            return $request->method() === 'GET'
                && str_starts_with($request->url(), self::API . '/companies?')
                && $request->hasHeader('Authorization', 'Bearer ' . self::KEY)
                && str_contains($request->header('User-Agent')[0], 'grades-bagisto/')
                && !str_contains($request->url(), self::KEY);
        });
    }

    public function testSendReviewRequestPostsJsonWithAnIdempotencyKey(): void
    {
        Http::fake([self::API . '/companies/' . self::BUSINESS . '/review-requests' => Http::response(['data' => ['id' => 'r1']], 202)]);

        $this->client()->sendReviewRequest(self::BUSINESS, ['contact' => ['email' => 'pat@example.com']]);

        Http::assertSent(fn (Request $r): bool => $r->method() === 'POST'
            && $r->hasHeader('Idempotency-Key')
            && $r->data() === ['contact' => ['email' => 'pat@example.com']]);
    }

    public function testNoCallWithoutAKeyOrWithABadBusinessId(): void
    {
        Http::fake();

        try {
            $this->client('')->listBusinesses();
            $this->fail('expected an error');
        } catch (GradesError $e) {
            $this->assertSame(401, $e->status);
            $this->assertStringContainsString('my.grades.com/connect', $e->getMessage());
        }

        try {
            $this->client()->sendReviewRequest('../companies', []);
            $this->fail('expected an error');
        } catch (GradesError $e) {
            $this->assertStringContainsString('Business ID', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    /** @return array<string, array{int, bool, string}> */
    public static function errors(): array
    {
        return [
            'opted out'    => [409, false, 'This contact opted out. (Grades.com, error 409)'],
            'plan limit'   => [402, false, 'This contact opted out. (Grades.com, error 402)'],
            'server error' => [503, true, 'This contact opted out. (Grades.com, error 503)'],
        ];
    }

    /** @dataProvider errors */
    #[\PHPUnit\Framework\Attributes\DataProvider('errors')]
    public function testErrorsCarryTheProblemDetail(int $status, bool $retry, string $message): void
    {
        Http::fake(['*' => Http::response(['type' => 'about:blank', 'title' => 'Conflict', 'status' => $status, 'detail' => 'This contact opted out.'], $status)]);

        try {
            $this->client()->sendReviewRequest(self::BUSINESS, []);
            $this->fail('expected an error');
        } catch (GradesError $e) {
            $this->assertSame($status, $e->status);
            $this->assertSame($retry, $e->retry);
            $this->assertSame($message, $e->getMessage());
        }
    }

    public function testRateLimitAndUnreachable(): void
    {
        Http::fake(['*' => Http::response('', 429, ['Retry-After' => '30'])]);

        try {
            $this->client()->listBusinesses();
            $this->fail('expected an error');
        } catch (GradesError $e) {
            $this->assertTrue($e->retry);
            $this->assertSame('Too many requests. Try again in 30 seconds. (Grades.com, error 429)', $e->getMessage());
        }

        Http::fake(['*' => fn () => throw new ConnectionException('timeout')]);

        try {
            $this->client()->listBusinesses();
            $this->fail('expected an error');
        } catch (GradesError $e) {
            $this->assertSame(0, $e->status);
            $this->assertTrue($e->retry);
        }
    }

    public function testTheKeyNeverAppearsInADump(): void
    {
        $this->assertStringNotContainsString(self::KEY, print_r($this->client(), true));
    }
}
