<?php

namespace GradesCom\Bagisto;

use GradesCom\Bagisto\Console\ListBusinesses;
use GradesCom\Bagisto\Jobs\SendReviewRequest;
use GradesCom\Bagisto\Listeners\EncryptApiKey;
use GradesCom\Bagisto\Listeners\OrderStatusChanged;
use GradesCom\Bagisto\Listeners\StorefrontWidget;
use GradesCom\Bagisto\Models\ReviewRequest;
use GradesCom\Bagisto\Support\RequestRules;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class GradesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Bagisto reads its admin configuration tree from config('core').
        $this->mergeConfigFrom(__DIR__ . '/../config/system.php', 'core');
        $this->mergeConfigFrom(__DIR__ . '/../config/grades-bagisto.php', 'grades-bagisto');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        $this->loadTranslationsFrom(__DIR__ . '/../resources/lang', 'grades');
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'grades');

        Event::listen('sales.order.update-status.after', [OrderStatusChanged::class, 'handle']);
        Event::listen('core.configuration.save.after', [EncryptApiKey::class, 'handle']);

        foreach (array_unique(StorefrontWidget::PLACEMENTS) as $event) {
            Event::listen($event, [StorefrontWidget::class, 'element']);
        }

        Event::listen(StorefrontWidget::LOADER_EVENT, [StorefrontWidget::class, 'loader']);

        if ($this->app->runningInConsole()) {
            $this->commands([ListBusinesses::class]);

            $this->publishes([
                __DIR__ . '/../config/grades-bagisto.php' => config_path('grades-bagisto.php'),
            ], 'grades-bagisto-config');
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call([self::class, 'retryWaiting'])->hourly()->name('grades-review-requests-retry');
            $schedule->call([self::class, 'prune'])->daily()->name('grades-review-requests-prune');
        });
    }

    /** Hourly: sends again the requests that could not reach Grades.com, for up to two days. */
    public static function retryWaiting(): void
    {
        ReviewRequest::query()
            ->where('status', RequestRules::RETRY)
            ->where('created_at', '>', now()->subDays(2))
            ->where('updated_at', '<', now()->subMinutes(50))
            ->limit(200)
            ->pluck('id')
            ->each(static function (int $id): void {
                $pending = SendReviewRequest::dispatch($id);

                if (config('grades-bagisto.queue_connection')) {
                    $pending->onConnection(config('grades-bagisto.queue_connection'));
                }

                if (config('grades-bagisto.queue')) {
                    $pending->onQueue(config('grades-bagisto.queue'));
                }
            });
    }

    /** Daily: the request log is cleared after 365 days. */
    public static function prune(): void
    {
        ReviewRequest::query()->where('created_at', '<', now()->subDays(365))->delete();
    }
}
