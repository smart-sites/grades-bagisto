<?php

namespace GradesCom\Bagisto\Support;

use GradesCom\Bagisto\Client\GradesError;

/**
 * The decisions of the extension: who to ask, what to send, and what an answer means.
 *
 * The same request for every customer: no rating question first, no filtering by satisfaction,
 * nothing offered in return.
 */
final class RequestRules
{
    // Statuses of a row in grades_review_requests.
    public const QUEUED = 'queued';       // waiting for the background job
    public const RETRY = 'retry';         // Grades.com could not be reached; tried again in an hour, three times at most
    public const SENT = 'sent';           // Grades.com accepted it and sends it with the business's campaign
    public const NOT_SENT = 'not_sent';   // Grades.com declined it, for example the customer opted out
    public const FAILED = 'failed';
    public const SKIPPED = 'skipped';
    public const CANCELLED = 'cancelled';

    /** A row in one of these counts for "at most one request per customer within the window". */
    public const COUNTS_FOR_WINDOW = [self::QUEUED, self::RETRY, self::SENT];

    public const MAX_ATTEMPTS = 3;

    public const COMPLETED = 'completed';

    /** Order statuses that stop a request that has not gone out yet (refunded or canceled). */
    public const STOPPING = ['canceled', 'closed'];

    public static function cleanEmail(mixed $value): string
    {
        $address = trim((string) $value);

        if (\strlen($address) > 254 || substr_count($address, '@') !== 1 || preg_match('/\s/', $address)) {
            return '';
        }

        [$local, $domain] = explode('@', $address);

        return $local !== '' && str_contains($domain, '.') ? $address : '';
    }

    public static function cleanPhone(mixed $value): string
    {
        $phone = trim((string) $value);
        $digits = preg_match_all('/\d/', $phone);

        return $digits >= 7 && $digits <= 15 ? mb_substr($phone, 0, 32) : '';
    }

    /**
     * The person to ask: name, the order email and the billing (else shipping) phone. Empty values are left out.
     *
     * @return array<string, string>
     */
    public static function contact(object $order): array
    {
        $name = trim(trim((string) data_get($order, 'customer_first_name')) . ' ' . trim((string) data_get($order, 'customer_last_name')));

        $contact = [
            'name'  => mb_substr($name, 0, 120),
            'email' => self::cleanEmail(data_get($order, 'customer_email')),
            'phone' => self::cleanPhone(data_get($order, 'billing_address.phone'))
                ?: self::cleanPhone(data_get($order, 'shipping_address.phone')),
        ];

        return array_filter($contact, static fn (string $value): bool => $value !== '');
    }

    /**
     * One key per customer for the window: the Bagisto customer ID, or for a guest a hash of the email
     * (the email itself is never stored by this extension).
     */
    public static function customerKey(object $order): string
    {
        $customerId = data_get($order, 'customer_id');

        if ($customerId && !data_get($order, 'is_guest')) {
            return 'customer:' . $customerId;
        }

        $email = self::cleanEmail(data_get($order, 'customer_email'));

        return $email !== '' ? 'guest:' . substr(hash('sha256', mb_strtolower($email)), 0, 40) : '';
    }

    public static function externalRef(int|string $orderId): string
    {
        return mb_substr('bagisto:order:' . $orderId, 0, 100);
    }

    /**
     * The body of POST /v1/companies/{company}/review-requests.
     *
     * No channel is forced: Grades.com uses the business's campaign, and texts only customers whose
     * consent to texts is on record at Grades.com.
     *
     * @param array<string, string> $contact
     *
     * @return array<string, mixed>
     */
    public static function body(array $contact, string $customerKey, int|string $orderId, int $delayHours): array
    {
        $body = [
            'contact'      => $contact + ['external_id' => mb_substr('bagisto:' . $customerKey, 0, 100)],
            'external_ref' => self::externalRef($orderId),
        ];

        $minutes = max(0, min($delayHours, Settings::MAX_DELAY_HOURS)) * 60;

        if ($minutes > 0) {
            $body['delay_minutes'] = $minutes;
        }

        return $body;
    }

    /**
     * [status, request id, message] for a 2xx answer.
     *
     * @param array<string, mixed> $result
     *
     * @return array{0: string, 1: ?string, 2: string}
     */
    public static function accepted(array $result): array
    {
        $data = \is_array($result['data'] ?? null) ? $result['data'] : [];
        $requestId = isset($data['id']) ? (string) $data['id'] : null;

        $message = !empty($result['meta']['existing'])
            ? 'This order already had a review request at Grades.com; nothing new was sent.'
            : 'Review request queued at Grades.com.';

        if (!empty($data['status'])) {
            $message .= ' Status: ' . $data['status'] . '.';
        }

        return [self::SENT, $requestId, $message];
    }

    /**
     * [status, message] for an error. Grades.com's own refusals (opted out, asked recently, plan limit)
     * are final; network trouble and server errors are tried again.
     *
     * @return array{0: string, 1: string}
     */
    public static function refused(GradesError $error, int $attempts): array
    {
        $message = $error->getMessage();

        if ($error->retry) {
            return $attempts < self::MAX_ATTEMPTS
                ? [self::RETRY, $message . ' It is tried again within an hour.']
                : [self::FAILED, $message];
        }

        if (\in_array($error->status, [402, 409, 422], true)) {
            return [self::NOT_SENT, $message];
        }

        return [self::FAILED, $message];
    }
}
