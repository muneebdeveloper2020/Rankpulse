<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SyncAiCatalog extends Command
{
    protected $signature = 'rankpulse:sync-ai-catalog';

    protected $description = 'Refresh supported ChatGPT and Gemini scraper countries and languages';

    public function handle(): int
    {
        $login = config('rankpulse.dataforseo_login');
        $password = config('rankpulse.dataforseo_password');
        if (blank($login) || blank($password)) {
            $this->error('Set DATAFORSEO_LOGIN and DATAFORSEO_PASSWORD first.');

            return self::FAILURE;
        }
        foreach (['chat_gpt', 'gemini'] as $platform) {
            foreach (['locations', 'languages'] as $kind) {
                $json = Http::withBasicAuth($login, $password)->acceptJson()->timeout(30)
                    ->get("https://api.dataforseo.com/v3/ai_optimization/{$platform}/llm_scraper/{$kind}")->throw()->json();
                if (($json['status_code'] ?? null) !== 20000 || ! is_array($json['tasks'][0]['result'] ?? null)) {
                    throw new RuntimeException("DataForSEO {$platform} {$kind} catalog request failed.");
                }
                foreach ($json['tasks'][0]['result'] as $item) {
                    if ($kind === 'locations' && ($item['location_type'] ?? null) === 'Country' && preg_match('/^[A-Z]{2}$/', $item['country_iso_code'] ?? '')) {
                        DB::table('ai_locations')->updateOrInsert(
                            ['platform' => $platform, 'country_code' => $item['country_iso_code']],
                            ['location_code' => $item['location_code'], 'name' => $item['location_name'], 'created_at' => now(), 'updated_at' => now()]
                        );
                    }
                    if ($kind === 'languages' && isset($item['language_code'], $item['language_name'])) {
                        DB::table('ai_languages')->updateOrInsert(
                            ['platform' => $platform, 'language_code' => $item['language_code']],
                            ['name' => $item['language_name'], 'created_at' => now(), 'updated_at' => now()]
                        );
                    }
                }
            }
        }
        $this->info('ChatGPT and Gemini country/language catalogs synced.');

        return self::SUCCESS;
    }
}
