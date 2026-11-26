<?php

namespace App\Services;

class RankExtractor
{
    /** @param array<int, array<string, mixed>> $items @param array<int, string> $domains @return array<string, array{position: int|null, ranking_url: string|null, status: string}> */
    public function extract(array $items, array $domains, int $depth): array
    {
        $results = [];
        foreach ($domains as $domain) {
            $results[$domain] = ['position' => null, 'ranking_url' => null, 'status' => 'not_found'];
        }

        foreach ($items as $item) {
            if (($item['type'] ?? null) !== 'organic') {
                continue;
            }

            $position = $item['rank_group'] ?? null;
            if (! is_numeric($position) || (int) $position < 1 || (int) $position > $depth) {
                continue;
            }

            $resultDomain = $this->normalizeDomain((string) ($item['domain'] ?? ''));
            foreach ($domains as $domain) {
                if (! $this->matchesDomain($resultDomain, $domain) || ($results[$domain]['position'] !== null && $results[$domain]['position'] <= (int) $position)) {
                    continue;
                }

                $results[$domain] = [
                    'position' => (int) $position,
                    'ranking_url' => $this->safeUrl($item['url'] ?? null),
                    'status' => 'found',
                ];
            }
        }

        return $results;
    }

    public function normalizeDomain(string $value): string
    {
        $host = parse_url(str_contains($value, '://') ? $value : 'https://'.$value, PHP_URL_HOST);

        return strtolower(preg_replace('/^www\./i', '', (string) $host));
    }

    private function matchesDomain(string $resultDomain, string $targetDomain): bool
    {
        return $resultDomain === $targetDomain || str_ends_with($resultDomain, '.'.$targetDomain);
    }

    private function safeUrl(mixed $value): ?string
    {
        if (! is_string($value) || ! filter_var($value, FILTER_VALIDATE_URL)) {
            return null;
        }

        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) ? $value : null;
    }
}
