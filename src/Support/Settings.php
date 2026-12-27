<?php

namespace GradesCom\Bagisto\Support;

use Illuminate\Support\Facades\DB;

/**
 * The extension's settings from Configure > Grades.com Reviews.
 *
 * Read straight from core_config on every call, so a long-running queue worker sees a change at once.
 * All fields are global (not per channel or locale).
 */
class Settings
{
    public const API_KEY = 'grades.settings.connection.api_key';
    public const BUSINESS_ID = 'grades.settings.connection.business_id';
    public const ENABLED = 'grades.settings.requests.enabled';
    public const DELAY_HOURS = 'grades.settings.requests.delay_hours';
    public const WINDOW_DAYS = 'grades.settings.requests.window_days';
    public const WIDGET_ENABLED = 'grades.settings.widget.enabled';
    public const WIDGET_PLACEMENT = 'grades.settings.widget.placement';
    public const WIDGET_CODE = 'grades.settings.widget.code';

    public const MAX_DELAY_HOURS = 720; // the API waits at most 43,200 minutes (30 days)
    public const MAX_WINDOW_DAYS = 365; // the request log is cleared after a year

    public function raw(string $code): ?string
    {
        $value = DB::table('core_config')->where('code', $code)->orderBy('id')->value('value');

        return $value === null ? null : (string) $value;
    }

    public function apiKey(): string
    {
        return ApiKeyVault::reveal($this->raw(self::API_KEY));
    }

    /** The business UUID, lowercased, or an empty string when it is missing or not a UUID. */
    public function businessId(): string
    {
        $value = strtolower(trim((string) $this->raw(self::BUSINESS_ID)));

        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $value) ? $value : '';
    }

    public function sendingEnabled(): bool
    {
        return (bool) (int) ($this->raw(self::ENABLED) ?? 0);
    }

    public function delayHours(): int
    {
        return self::between($this->raw(self::DELAY_HOURS), 24, 0, self::MAX_DELAY_HOURS);
    }

    public function windowDays(): int
    {
        return self::between($this->raw(self::WINDOW_DAYS), 90, 1, self::MAX_WINDOW_DAYS);
    }

    public function widgetEnabled(): bool
    {
        return (bool) (int) ($this->raw(self::WIDGET_ENABLED) ?? 0);
    }

    public function widgetPlacement(): string
    {
        return $this->raw(self::WIDGET_PLACEMENT) ?: 'product_description';
    }

    public function widgetCode(): string
    {
        return (string) $this->raw(self::WIDGET_CODE);
    }

    private static function between(?string $value, int $default, int $min, int $max): int
    {
        if ($value === null || trim($value) === '' || !is_numeric(trim($value))) {
            return $default;
        }

        return max($min, min((int) $value, $max));
    }
}
