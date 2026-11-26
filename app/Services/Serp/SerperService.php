<?php

namespace App\Services\Serp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SerperService
{
    private const ENDPOINT = 'https://google.serper.dev/search';

    public function configured(): bool
    {
        return filled(config('rankpulse.serper_api_key'));
    }

    /**
     * Run one live Google search through Serper and return the decoded response.
     *
     * @return array{searchParameters: array<string, mixed>, organic: array<int, array<string, mixed>>, credits?: int}&array<string, mixed>
     *
     * @throws ProviderSubmissionRejected when Serper definitively refuses or fails the request.
     * @throws RuntimeException when the outcome is unknown (timeout, dropped connection, unreadable body).
     */
    public function search(string $query, string $country, string $language, string $device = 'desktop', int $page = 1): array
    {
        $key = config('rankpulse.serper_api_key');
        if (! is_string($key) || $key === '') {
            throw new RuntimeException('Serper credentials are not configured.');
        }

        $query = trim($query);
        if ($query === '') {
            throw new ProviderSubmissionRejected('Serper rejected search: the query is empty.');
        }

        $payload = ['q' => $query, 'gl' => strtolower($country), 'hl' => strtolower($language)];
        if ($device === 'mobile') {
            $payload['device'] = 'mobile';
        }
        if ($page > 1) {
            $payload['page'] = $page;
        }

        try {
            $response = Http::withHeaders(['X-API-KEY' => $key])->acceptJson()->asJson()->connectTimeout(5)->timeout(20)->post(self::ENDPOINT, $payload);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('Serper did not answer in time; the outcome of this search is unknown.', 0, $exception);
        }

        if ($response->failed()) {
            $message = $response->json('message');

            throw new ProviderSubmissionRejected('Serper rejected search: HTTP '.$response->status().(is_string($message) && $message !== '' ? ' '.mb_substr($message, 0, 200) : ''));
        }

        $json = $response->json();
        if (! is_array($json) || ! is_array($json['searchParameters'] ?? null)) {
            throw new RuntimeException('Serper returned a response that could not be read.');
        }
        $json['organic'] = is_array($json['organic'] ?? null) ? array_values(array_filter($json['organic'], 'is_array')) : [];

        return $json;
    }
}
