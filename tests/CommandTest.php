<?php

namespace GradesCom\Bagisto\Tests;

use GradesCom\Bagisto\Support\Settings;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

class CommandTest extends TestCase
{
    public function testListsTheBusinessesAndSendsNothing(): void
    {
        Http::fake([self::API . '/companies*' => Http::response(['data' => [['uuid' => self::BUSINESS, 'name' => 'Acme Shop', 'location_nickname' => 'Downtown']]])]);
        $this->setConfig(Settings::API_KEY, self::KEY);
        Event::dispatch('core.configuration.save.after');

        $this->artisan('grades:businesses')
            ->expectsTable(['Business ID', 'Name', 'Location'], [[self::BUSINESS, 'Acme Shop', 'Downtown']])
            ->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn ($r): bool => $r->method() === 'GET');
    }

    public function testWithoutAKey(): void
    {
        Http::fake();

        $this->artisan('grades:businesses')->assertFailed();

        Http::assertNothingSent();
    }
}
