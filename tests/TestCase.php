<?php

namespace GradesCom\Bagisto\Tests;

use GradesCom\Bagisto\GradesServiceProvider;
use GradesCom\Bagisto\Support\Settings;
use GradesCom\Bagisto\Tests\Fixtures\TestOrder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Orchestra;

/**
 * Runs without Bagisto: core_config and orders are small stand-in tables with Bagisto's column names,
 * and every call to Grades.com is answered by Http::fake, so nothing is sent to anyone.
 */
abstract class TestCase extends Orchestra
{
    public const BUSINESS = '8a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d';
    public const KEY = 'gk_live_test_0123456789';
    public const API = 'https://api.test/api/v1';

    protected function getPackageProviders($app): array
    {
        return [GradesServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $app['config']->set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));
        $app['config']->set('grades-bagisto.api_base', self::API);
        $app['config']->set('grades-bagisto.order_model', TestOrder::class);
        $app['config']->set('queue.default', 'sync');
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        Schema::create('core_config', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('code');
            $table->text('value');
            $table->string('channel_code')->nullable();
            $table->string('locale_code')->nullable();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('status')->default('pending');
            $table->string('customer_email')->nullable();
            $table->string('customer_first_name')->nullable();
            $table->string('customer_last_name')->nullable();
            $table->unsignedInteger('customer_id')->nullable();
            $table->boolean('is_guest')->default(false);
            $table->string('billing_phone')->nullable();
            $table->decimal('grand_total', 12, 4)->default(0);
        });
    }

    protected function setConfig(string $code, string $value): void
    {
        DB::table('core_config')->updateOrInsert(['code' => $code], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function turnOn(): void
    {
        $this->setConfig(Settings::API_KEY, self::KEY);
        $this->setConfig(Settings::BUSINESS_ID, self::BUSINESS);
        $this->setConfig(Settings::ENABLED, '1');
    }

    /** @param array<string, mixed> $attributes */
    protected function order(array $attributes = []): TestOrder
    {
        return TestOrder::query()->create($attributes + [
            'status'              => 'completed',
            'customer_email'      => 'pat@example.com',
            'customer_first_name' => 'Pat',
            'customer_last_name'  => 'Lee',
            'customer_id'         => 7,
            'is_guest'            => false,
            'billing_phone'       => '+1 212 555 0100',
            'grand_total'         => 129.5,
        ]);
    }
}
