<?php

namespace GradesCom\Bagisto\Listeners;

use GradesCom\Bagisto\Support\ApiKeyVault;
use GradesCom\Bagisto\Support\Settings;
use Illuminate\Support\Facades\DB;

/**
 * Listens to Bagisto's "core.configuration.save.after" event and encrypts a newly pasted API key.
 *
 * The admin form shows the stored (encrypted) value in a password field and posts it back unchanged,
 * so an already encrypted value is left as it is.
 */
class EncryptApiKey
{
    public function handle(): void
    {
        try {
            $rows = DB::table('core_config')->where('code', Settings::API_KEY)->get(['id', 'value']);

            foreach ($rows as $row) {
                $value = trim((string) $row->value);

                if ($value === '' || ApiKeyVault::isSealed($value)) {
                    continue;
                }

                DB::table('core_config')->where('id', $row->id)->update([
                    'value'      => ApiKeyVault::seal($value),
                    'updated_at' => now(),
                ]);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
