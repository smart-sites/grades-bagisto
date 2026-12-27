<?php

namespace GradesCom\Bagisto\Client;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * A small client for the Grades.com Reviews API (https://app.grades.com/openapi.json).
 *
 * Uses three operations only: GET /v1/companies, POST /v1/companies/{company}/review-requests and
 * POST /v1/companies/{company}/review-requests/{request}/cancel.
 */
class GradesClient
{
    public const BASE_URL = 'https://app.grades.com/api/v1';
    public const VERSION = '1.0.0';
    public const KEY_MESSAGE = 'Add a valid Grades.com API key. Create one at https://my.grades.com/connect.';
    private const TIMEOUT = 30;

    private string $apiKey;
    private string $baseUrl;

    public function __construct(string $apiKey, ?string $baseUrl = null)
    {
        $this->apiKey = trim($apiKey);
        $this->baseUrl = rtrim($baseUrl ?: self::BASE_URL, '/');
    }

    public function __debugInfo(): array
    {
        return ['baseUrl' => $this->baseUrl];
    }

    /**
     * The businesses (locations) the key can reach. Reads only.
     *
     * @return list<array<string, mixed>>
     */
    public function listBusinesses(): array
    {
        $data = $this->call('GET', '/companies', ['limit' => 100])['data'] ?? [];

        return \is_array($data) ? array_values($data) : [];
    }

    /**
     * Queues one review request: Grades.com emails (or texts) a real customer.
     *
     * Only called after the store owner turned sending on. The same external_ref never sends twice.
     *
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    public function sendReviewRequest(string $company, array $body, ?string $idempotencyKey = null): array
    {
        return $this->call(
            'POST',
            '/companies/' . self::uuid($company, 'The Business ID must be an ID such as 4b2551e3-0000-4000-8000-000000000000.') . '/review-requests',
            $body,
            $idempotencyKey ?: (string) Str::uuid()
        );
    }

    /**
     * Stops a request that is still waiting to be sent.
     *
     * @return array<string, mixed>
     */
    public function cancelReviewRequest(string $company, string $requestId): array
    {
        return $this->call(
            'POST',
            '/companies/' . self::uuid($company, 'The Business ID must be an ID such as 4b2551e3-0000-4000-8000-000000000000.')
                . '/review-requests/' . self::uuid($requestId, 'This review request has no Grades.com ID.') . '/cancel',
            []
        );
    }

    /**
     * @param array<string, mixed>|null $body JSON body, or query parameters for GET.
     *
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, ?array $body = null, ?string $idempotencyKey = null): array
    {
        $key = $this->apiKey;

        if ($key === '' || !preg_match('/^[\x21-\x7E]+$/', $key)) {
            throw new GradesError(self::KEY_MESSAGE, 401);
        }

        $headers = ['User-Agent' => 'grades-bagisto/' . self::VERSION];

        if ($idempotencyKey !== null) {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        $request = Http::withToken($key)
            ->acceptJson()
            ->withHeaders($headers)
            ->timeout(self::TIMEOUT)
            ->withoutRedirecting();

        try {
            $response = $method === 'GET'
                ? $request->get($this->baseUrl . $path, $body ?? [])
                : $request->asJson()->send($method, $this->baseUrl . $path, ['json' => $body ?: (object) []]);
        } catch (ConnectionException) {
            throw new GradesError('Could not reach Grades.com.', 0, true);
        }

        $status = $response->status();
        $data = json_decode($response->body(), true);

        if ($status >= 200 && $status < 300) {
            if (!\is_array($data)) {
                throw new GradesError('Grades.com sent an answer this extension could not read.', $status, true);
            }

            return $data;
        }

        $detail = '';

        if (\is_array($data)) {
            $detail = mb_substr((string) ($data['detail'] ?? $data['title'] ?? ''), 0, 500);
        }

        if ($status === 401 && $detail === '') {
            $detail = self::KEY_MESSAGE;
        }

        if ($status === 429) {
            $detail = $detail ?: 'Too many requests.';
            $wait = $response->header('Retry-After');

            if (ctype_digit($wait)) {
                $detail .= " Try again in {$wait} seconds.";
            }
        }

        throw new GradesError(
            ($detail ?: 'The request did not work.') . " (Grades.com, error {$status})",
            $status,
            $status === 429 || $status >= 500
        );
    }

    private static function uuid(string $value, string $message): string
    {
        $value = strtolower(trim($value));

        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $value)) {
            throw new GradesError($message);
        }

        return $value;
    }
}
