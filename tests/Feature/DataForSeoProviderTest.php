<?php

namespace Tests\Feature;

use App\Services\Serp\DataForSeoProvider;
use App\Services\Serp\ProviderSubmissionRejected;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class DataForSeoProviderTest extends TestCase
{
    public function test_standard_task_post_result_and_ready_task_mapping(): void
    {
        config()->set('rankpulse.dataforseo_login', 'test-login');
        config()->set('rankpulse.dataforseo_password', 'test-password');
        Http::fake([
            '*/task_post' => Http::response(['status_code' => 20000, 'tasks' => [['id' => 'provider-id', 'status_code' => 20100, 'status_message' => 'Task Created', 'cost' => 0.0012]]]),
            '*/task_get/advanced/provider-id' => Http::response(['status_code' => 20000, 'tasks' => [['id' => 'provider-id', 'status_code' => 20000, 'status_message' => 'Ok', 'result' => [['items' => [['type' => 'organic', 'rank_group' => 1, 'domain' => 'example.com']]]]]]]),
            '*/tasks_ready' => Http::response(['status_code' => 20000, 'tasks' => [['result' => [['id' => 'provider-id', 'tag' => 'rankpulse-check-1']]]]]),
        ]);

        $provider = new DataForSeoProvider;
        $task = $provider->submit(['keyword' => 'seo', 'location_code' => 2840, 'language_code' => 'en', 'device' => 'desktop', 'depth' => 20]);
        $this->assertSame('provider-id', $task['id']);
        $this->assertSame('example.com', $provider->result('provider-id')['result'][0]['items'][0]['domain']);
        $this->assertSame('rankpulse-check-1', $provider->readyTasks()[0]['tag']);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/task_post') && $request->hasHeader('Authorization') && $request[0]['depth'] === 20);
    }

    public function test_missing_credentials_are_rejected_without_a_network_call(): void
    {
        config()->set('rankpulse.dataforseo_login', null);
        config()->set('rankpulse.dataforseo_password', null);
        Http::fake();
        $this->expectExceptionMessage('credentials are not configured');
        (new DataForSeoProvider)->submit(['keyword' => 'seo']);
    }

    public function test_explicit_provider_error_is_classified_as_rejected(): void
    {
        config()->set('rankpulse.dataforseo_login', 'test-login');
        config()->set('rankpulse.dataforseo_password', 'test-password');
        Http::fake(['*/task_post' => Http::response(['status_code' => 20000, 'tasks' => [['status_code' => 40501, 'status_message' => 'Invalid location']]])]);

        $this->expectException(ProviderSubmissionRejected::class);
        (new DataForSeoProvider)->submit(['keyword' => 'seo']);
    }

    public function test_success_without_task_id_is_classified_as_uncertain(): void
    {
        config()->set('rankpulse.dataforseo_login', 'test-login');
        config()->set('rankpulse.dataforseo_password', 'test-password');
        Http::fake(['*/task_post' => Http::response(['status_code' => 20000, 'tasks' => [['status_code' => 20100, 'status_message' => 'Task Created']]])]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('acceptance is unknown');
        (new DataForSeoProvider)->submit(['keyword' => 'seo']);
    }

    public function test_completed_task_without_result_is_an_error_instead_of_permanent_pending(): void
    {
        config()->set('rankpulse.dataforseo_login', 'test-login');
        config()->set('rankpulse.dataforseo_password', 'test-password');
        Http::fake(['*/task_get/advanced/provider-id' => Http::response([
            'status_code' => 20000, 'tasks' => [['status_code' => 20000, 'result' => null]],
        ])]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('without a usable result');
        (new DataForSeoProvider)->result('provider-id');
    }
}
