<?php

return [
    'registration_enabled' => (bool) env('RANKPULSE_REGISTRATION_ENABLED', env('APP_ENV', 'production') !== 'production'),
    'provider' => env('RANKPULSE_PROVIDER', 'dataforseo'),
    'dataforseo_login' => env('DATAFORSEO_LOGIN'),
    'dataforseo_password' => env('DATAFORSEO_PASSWORD'),
    'serper_api_key' => env('SERPER_API_KEY'),
    'serper_cost_per_credit' => (float) env('SERPER_COST_PER_CREDIT', 0.001),
    'daily_task_budget' => (int) env('RANKPULSE_DAILY_TASK_BUDGET', 100),
    'batch_size' => (int) env('RANKPULSE_BATCH_SIZE', 20),
    'ai_daily_task_budget' => (int) env('RANKPULSE_AI_DAILY_TASK_BUDGET', 20),
    'ai_batch_size' => (int) env('RANKPULSE_AI_BATCH_SIZE', 5),
    'ai_prompt_limit' => (int) env('RANKPULSE_AI_PROMPT_LIMIT', 100),
    'depth' => 20,
    'evidence_retention_days' => 30,
    'countries' => [
        'NO' => ['name' => 'Norway', 'location_code' => 2578, 'language_code' => 'no'],
        'SE' => ['name' => 'Sweden', 'location_code' => 2752, 'language_code' => 'sv'],
        'DK' => ['name' => 'Denmark', 'location_code' => 2208, 'language_code' => 'da'],
        'US' => ['name' => 'United States', 'location_code' => 2840, 'language_code' => 'en'],
        'AU' => ['name' => 'Australia', 'location_code' => 2036, 'language_code' => 'en'],
        'SA' => ['name' => 'Saudi Arabia', 'location_code' => 2682, 'language_code' => 'ar'],
    ],
];
