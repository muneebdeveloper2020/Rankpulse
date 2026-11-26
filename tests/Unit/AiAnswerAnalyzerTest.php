<?php

namespace Tests\Unit;

use App\Services\Ai\AiAnswerAnalyzer;
use App\Services\RankExtractor;
use PHPUnit\Framework\TestCase;

class AiAnswerAnalyzerTest extends TestCase
{
    public function test_mention_and_citation_are_separate_and_unused_search_results_do_not_count(): void
    {
        $analyzer = new AiAnswerAnalyzer(new RankExtractor);
        $analysis = $analyzer->analyze([
            'markdown' => 'Consider Acme for this project.',
            'search_results' => [['url' => 'https://acme.example/unused', 'domain' => 'acme.example']],
            'sources' => [['url' => 'https://other.example/source', 'domain' => 'other.example']],
            'items' => [],
        ], 'Acme', [], 'acme.example');

        $this->assertTrue($analysis['mentioned']);
        $this->assertFalse($analysis['cited']);
        $this->assertSame(1, $analysis['source_count']);
        $this->assertSame(0, $analysis['citation_count']);
    }

    public function test_own_domain_source_counts_as_citation_without_brand_mention(): void
    {
        $analyzer = new AiAnswerAnalyzer(new RankExtractor);
        $analysis = $analyzer->analyze([
            'markdown' => 'A useful source is available.',
            'sources' => [['url' => 'https://blog.acme.example/guide', 'domain' => 'blog.acme.example', 'title' => 'Guide']],
            'items' => [],
        ], 'Acme', [], 'acme.example');

        $this->assertFalse($analysis['mentioned']);
        $this->assertTrue($analysis['cited']);
        $this->assertSame(1, $analysis['citation_count']);
        $this->assertSame('blog.acme.example', $analysis['sources'][0]['domain']);
    }

    public function test_alias_and_provider_brand_entity_can_identify_a_mention(): void
    {
        $analyzer = new AiAnswerAnalyzer(new RankExtractor);
        $byAlias = $analyzer->analyze(['markdown' => 'Try A.C.M.E. today.', 'items' => []], 'Acme Company', ['A.C.M.E.'], 'acme.example');
        $byEntity = $analyzer->analyze(['markdown' => 'Compare your options.', 'brand_entities' => [['title' => 'Acme Company']], 'items' => []], 'Acme Company', [], 'acme.example');

        $this->assertTrue($byAlias['mentioned']);
        $this->assertTrue($byEntity['mentioned']);
    }
}
