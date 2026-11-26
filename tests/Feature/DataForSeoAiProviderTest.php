<?php

namespace Tests\Feature;

use App\Services\Ai\DataForSeoAiProvider;
use App\Services\Serp\ProviderSubmissionRejected;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DataForSeoAiProviderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('rankpulse.dataforseo_login', 'login');
        config()->set('rankpulse.dataforseo_password', 'password');
    }

    public function test_standard_submission_result_and_ready_endpoints_are_platform_specific(): void
    {
        Http::fake([
            '*/chat_gpt/llm_scraper/task_post' => Http::response(['status_code' => 20000, 'tasks' => [['status_code' => 20100, 'id' => 'abc', 'cost' => 0.003, 'status_message' => 'Task Created']]]),
            '*/chat_gpt/llm_scraper/task_get/advanced/abc' => Http::response(['status_code' => 20000, 'tasks' => [['status_code' => 20000, 'result' => [['markdown' => 'Answer', 'items' => []]]]]]),
            '*/gemini/llm_scraper/tasks_ready' => Http::response([
                'status_code' => 20000,
                'tasks' => [['result' => [['id' => 'gem-1', 'tag' => 'rankpulse-ai-7']]]],
            ]),
        ]);
        $provider = new DataForSeoAiProvider;
        $this->assertSame('abc', $provider->submit('chat_gpt', ['keyword' => 'SEO tools', 'location_code' => 2840, 'language_code' => 'en', 'tag' => 'rankpulse-ai-7'])['id']);
        $this->assertSame('Answer', $provider->result('chat_gpt', 'abc')['result'][0]['markdown']);
        $this->assertSame([['id' => 'gem-1', 'tag' => 'rankpulse-ai-7']], $provider->readyTasks('gemini'));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/chat_gpt/llm_scraper/task_post') && $request->data()[0]['location_code'] === 2840);
    }

    public function test_rejected_task_is_distinguished_from_unknown_submission(): void
    {
        Http::fake(['*/gemini/llm_scraper/task_post' => Http::response([
            'status_code' => 20000,
            'tasks' => [['status_code' => 40000, 'status_message' => 'Invalid task']],
        ])]);
        $this->expectException(ProviderSubmissionRejected::class);
        (new DataForSeoAiProvider)->submit('gemini', ['keyword' => 'SEO tools']);
    }
}
