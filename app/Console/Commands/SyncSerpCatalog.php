<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SyncSerpCatalog extends Command
{
    protected $signature = 'rankpulse:sync-locations';

    protected $description = 'Refresh supported Google countries and languages from DataForSEO';

    public function handle(): int
    {
        $login = config('rankpulse.dataforseo_login');
        $password = config('rankpulse.dataforseo_password');
        if (blank($login) || blank($password)) {
            $this->error('Set DATAFORSEO_LOGIN and DATAFORSEO_PASSWORD first.');

            return self::FAILURE;
        }

        foreach (['locations', 'languages'] as $kind) {
            $response = Http::withBasicAuth($login, $password)->acceptJson()->timeout(30)->get("https://api.dataforseo.com/v3/serp/google/{$kind}")->throw()->json();
            if (($response['status_code'] ?? null) !== 20000) {
                throw new RuntimeException("DataForSEO {$kind} request failed: ".($response['status_message'] ?? 'unknown error'));
            }
            $items = $response['tasks'][0]['result'] ?? [];
            foreach ($items as $item) {
                if ($kind === 'locations' && ($item['location_type'] ?? null) === 'Country' && preg_match('/^[A-Z]{2}$/', $item['country_iso_code'] ?? '')) {
                    DB::table('serp_locations')->updateOrInsert(['location_code' => $item['location_code']], ['country_code' => $item['country_iso_code'], 'name' => $item['location_name'], 'created_at' => now(), 'updated_at' => now()]);
                }
                if ($kind === 'languages' && isset($item['language_code'], $item['language_name'])) {
                    DB::table('serp_languages')->updateOrInsert(['language_code' => $item['language_code']], ['name' => $item['language_name'], 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
        $this->info('Google country and language catalog synced from DataForSEO.');

        return self::SUCCESS;
    }
}
