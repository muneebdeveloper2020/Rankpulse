<?php

namespace App\Services\Serp;

class ProviderConfig
{
    /**
     * The configured Google organic provider key.
     */
    public static function name(): string
    {
        return config('rankpulse.provider') === 'serper' ? 'serper' : 'dataforseo';
    }

    /**
     * Whether the active provider has the credentials it needs to make live requests.
     */
    public static function configured(): bool
    {
        if (self::name() === 'serper') {
            return filled(config('rankpulse.serper_api_key'));
        }

        return filled(cxdonfig('rankpulse.dataforseo_login')) && filled(config('rankpulse.dataforseo_password'));
    }

    /**
     * Whether a submitted check completes within the same collection run.
     */
    public static function answersImmediately(): bool
    {
        return self::name() === 'serper';
    }

    public static function label(): string
    {
        return self::name() === 'serper' ? 'Serper' : 'DataForSEO';
    }

    public static function engineLabel(): string
    {
        return self::name() === 'serper' ? 'Serper Google Search API' : 'DataForSEO Google Organic Standard';
    }
}
