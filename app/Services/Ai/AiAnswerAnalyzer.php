<?php

namespace App\Services\Ai;

use App\Services\RankExtractor;
use UnexpectedValueException;

class AiAnswerAnalyzer
{
    public function __construct(private RankExtractor $domains) {}

    /** @return array{answer: string, mentioned: bool, cited: bool, citation_count: int, source_count: int, sources: array<int, array{domain: string, url: string, title: string|null, is_own_domain: bool}>} */
    public function analyze(array $result, string $brandName, array $aliases, string $siteDomain): array
    {
        if (! array_key_exists('items', $result) || ! is_array($result['items'])) {
            throw new UnexpectedValueException('AI provider result has no usable answer items.');
        }
        $items = $result['items'];
        $answer = is_string($result['markdown'] ?? null) && trim($result['markdown']) !== ''
            ? trim($result['markdown'])
            : trim(implode("\n\n", array_filter(array_map(fn ($item) => is_array($item) ? ($item['markdown'] ?? $item['original_text'] ?? $item['text'] ?? '') : '', $items), 'is_string')));
        if ($answer === '') {
            throw new UnexpectedValueException('AI provider result has no answer text.');
        }

        $names = array_values(array_unique(array_filter(array_map('trim', array_merge([$brandName], $aliases)), fn ($name) => mb_strlen($name) >= 2)));
        $plainAnswer = preg_replace('/\]\(https?:\/\/[^)]+\)/iu', ']', $answer);
        $plainAnswer = preg_replace('/https?:\/\/\S+/iu', '', $plainAnswer);
        $mentioned = false;
        foreach ($names as $name) {
            if (preg_match('/(?<![\pL\pN])'.preg_quote($name, '/').'(?![\pL\pN])/iu', $plainAnswer)) {
                $mentioned = true;
                break;
            }
        }
        if (! $mentioned) {
            $entities = array_merge(is_array($result['brand_entities'] ?? null) ? $result['brand_entities'] : [], ...array_map(fn ($item) => is_array($item) && is_array($item['brand_entities'] ?? null) ? $item['brand_entities'] : [], $items));
            foreach ($entities as $entity) {
                if (is_array($entity) && in_array(mb_strtolower(trim((string) ($entity['title'] ?? ''))), array_map('mb_strtolower', $names), true)) {
                    $mentioned = true;
                    break;
                }
            }
        }

        $rawSources = is_array($result['sources'] ?? null) ? $result['sources'] : [];
        foreach ($items as $item) {
            if (is_array($item) && is_array($item['sources'] ?? null)) {
                $rawSources = array_merge($rawSources, $item['sources']);
            }
        }
        $sources = [];
        foreach ($rawSources as $source) {
            if (! is_array($source) || ! is_string($source['url'] ?? null) || ! filter_var($source['url'], FILTER_VALIDATE_URL)) {
                continue;
            }
            $url = $source['url'];
            if (! in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
                continue;
            }
            $domain = $this->domains->normalizeDomain($url);
            if ($domain === '' || isset($sources[$url])) {
                continue;
            }
            $own = $domain === $siteDomain || str_ends_with($domain, '.'.$siteDomain);
            $sources[$url] = ['domain' => $domain, 'url' => $url, 'title' => isset($source['title']) ? mb_substr((string) $source['title'], 0, 255) : null, 'is_own_domain' => $own];
        }
        $ownCount = count(array_filter($sources, fn ($source) => $source['is_own_domain']));

        return ['answer' => $answer, 'mentioned' => $mentioned, 'cited' => $ownCount > 0, 'citation_count' => $ownCount, 'source_count' => count($sources), 'sources' => array_values($sources)];
    }
}
