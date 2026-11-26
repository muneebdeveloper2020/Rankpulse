<?php

namespace Tests\Unit;

use App\Services\RankExtractor;
use PHPUnit\Framework\TestCase;

class RankExtractorTest extends TestCase
{
    public function test_only_organic_results_within_depth_are_ranked(): void
    {
        $result = (new RankExtractor)->extract([
            ['type' => 'featured_snippet', 'rank_group' => 1, 'domain' => 'example.com'],
            ['type' => 'organic', 'rank_group' => 2, 'domain' => 'blog.example.com', 'url' => 'https://blog.example.com/a'],
            ['type' => 'organic', 'rank_group' => 21, 'domain' => 'rival.com', 'url' => 'https://rival.com/a'],
        ], ['example.com', 'rival.com'], 20);
        $this->assertSame(2, $result['example.com']['position']);
        $this->assertNull($result['rival.com']['position']);
        $this->assertSame('not_found', $result['rival.com']['status']);
    }

    public function test_untrusted_ranking_urls_are_not_exposed_as_links(): void
    {
        $result = (new RankExtractor)->extract([
            ['type' => 'organic', 'rank_group' => 1, 'domain' => 'example.com', 'url' => 'javascript:alert(1)'],
        ], ['example.com'], 20);

        $this->assertSame(1, $result['example.com']['position']);
        $this->assertNull($result['example.com']['ranking_url']);
    }

    public function test_best_organic_position_wins_when_items_are_out_of_order(): void
    {
        $result = (new RankExtractor)->extract([
            ['type' => 'organic', 'rank_group' => 12, 'domain' => 'example.com', 'url' => 'https://example.com/later'],
            ['type' => 'organic', 'rank_group' => 3, 'domain' => 'blog.example.com', 'url' => 'https://blog.example.com/best'],
        ], ['example.com'], 20);

        $this->assertSame(3, $result['example.com']['position']);
        $this->assertSame('https://blog.example.com/best', $result['example.com']['ranking_url']);
    }
}
