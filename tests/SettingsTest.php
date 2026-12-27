<?php

namespace GradesCom\Bagisto\Tests;

use GradesCom\Bagisto\Support\ApiKeyVault;
use GradesCom\Bagisto\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

class SettingsTest extends TestCase
{
    public function testDefaultsWhenNothingIsSaved(): void
    {
        $settings = app(Settings::class);

        $this->assertFalse($settings->sendingEnabled());
        $this->assertSame('', $settings->apiKey());
        $this->assertSame('', $settings->businessId());
        $this->assertSame(24, $settings->delayHours());
        $this->assertSame(90, $settings->windowDays());
        $this->assertFalse($settings->widgetEnabled());
        $this->assertSame('product_description', $settings->widgetPlacement());
    }

    public function testNumbersAreKeptInRangeAndTheBusinessIdMustBeAUuid(): void
    {
        $this->setConfig(Settings::DELAY_HOURS, '9999');
        $this->setConfig(Settings::WINDOW_DAYS, '0');
        $this->setConfig(Settings::BUSINESS_ID, 'not-a-uuid');
        $settings = app(Settings::class);

        $this->assertSame(720, $settings->delayHours());
        $this->assertSame(1, $settings->windowDays());
        $this->assertSame('', $settings->businessId());

        $this->setConfig(Settings::BUSINESS_ID, ' 8A1B2C3D-4E5F-4A6B-8C7D-9E0F1A2B3C4D ');
        $this->assertSame(self::BUSINESS, $settings->businessId());
    }

    public function testTheApiKeyIsEncryptedAfterTheConfigurationIsSaved(): void
    {
        $this->setConfig(Settings::API_KEY, '  ' . self::KEY . ' ');

        Event::dispatch('core.configuration.save.after');

        $stored = DB::table('core_config')->where('code', Settings::API_KEY)->value('value');
        $this->assertStringStartsWith(ApiKeyVault::PREFIX, $stored);
        $this->assertStringNotContainsString(self::KEY, $stored);
        $this->assertSame(self::KEY, app(Settings::class)->apiKey());

        // The form posts the encrypted value back unchanged: it is not encrypted twice.
        Event::dispatch('core.configuration.save.after');
        $this->assertSame($stored, DB::table('core_config')->where('code', Settings::API_KEY)->value('value'));
    }

    public function testAKeyThatCannotBeDecryptedCountsAsMissing(): void
    {
        $this->setConfig(Settings::API_KEY, ApiKeyVault::PREFIX . 'garbage');

        $this->assertSame('', app(Settings::class)->apiKey());
    }

    public function testTheAdminConfigurationIsRegisteredForBagisto(): void
    {
        $keys = array_column(config('core'), 'key');

        $this->assertContains('grades.settings.connection', $keys);
        $this->assertContains('grades.settings.requests', $keys);
        $this->assertContains('grades.settings.widget', $keys);

        $fields = collect(config('core'))->firstWhere('key', 'grades.settings.connection')['fields'];
        $this->assertSame('password', collect($fields)->firstWhere('name', 'api_key')['type']);

        $enabled = collect(collect(config('core'))->firstWhere('key', 'grades.settings.requests')['fields'])->firstWhere('name', 'enabled');
        $this->assertSame(0, $enabled['default'], 'Sending is off until the store owner turns it on.');

        $this->assertSame('Grades.com API key', __('grades::app.admin.config.connection.api-key'));
    }
}
