<?php

namespace GradesCom\Bagisto\Console;

use GradesCom\Bagisto\Client\GradesClient;
use GradesCom\Bagisto\Client\GradesError;
use GradesCom\Bagisto\Support\Settings;
use Illuminate\Console\Command;

/**
 * Tests the connection and lists the businesses the API key can reach. Reads only; sends nothing.
 */
class ListBusinesses extends Command
{
    protected $signature = 'grades:businesses';

    protected $description = 'Test the Grades.com connection and list the businesses (Business IDs) your API key can reach';

    public function handle(Settings $settings): int
    {
        $key = $settings->apiKey();

        if ($key === '') {
            $this->error(__('grades::app.command.no-key'));

            return self::FAILURE;
        }

        try {
            $businesses = (new GradesClient($key, (string) config('grades-bagisto.api_base')))->listBusinesses();
        } catch (GradesError $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }

        if (!$businesses) {
            $this->warn(__('grades::app.command.none'));

            return self::FAILURE;
        }

        $this->table(['Business ID', 'Name', 'Location'], array_map(static fn (array $b): array => [
            (string) ($b['uuid'] ?? ''),
            (string) ($b['name'] ?? ''),
            (string) ($b['location_nickname'] ?? ''),
        ], $businesses));

        $this->line(__('grades::app.command.read-only'));

        return self::SUCCESS;
    }
}
