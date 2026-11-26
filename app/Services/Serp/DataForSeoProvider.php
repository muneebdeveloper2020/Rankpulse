<?php

namespace App\Services\Serp;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class DataForSeoProvider implements SerpProvider
{
    /** @param array<string, mixed> $request @return array<string, mixed> */
    public function submit(array $request): array
    {
        $httpResponse = $this->client()->post('https://api.dataforseo.com/v3/serp/google/organic/task_post', [$request]);
        if ($httpResponse->clientError()) {
            throw new ProviderSubmissionRejected('DataForSEO rejected task: HTTP '.$httpResponse->status());
        }
        $response = $httpResponse->throw()->json();
        $task = $response['tasks'][0] ?? null;

        if (isset($response['status_code']) && $response['status_code'] !== 20000) {
            throw new ProviderSubmissionRejected('DataForSEO rejected task: '.($task['status_message'] ?? $response['status_message'] ?? 'unknown error'));
        }
        if (isset($task['status_code']) && $task['status_code'] !== 20100) {
            throw new ProviderSubmissionRejected('DataForSEO rejected task: '.($task['status_message'] ?? 'unknown error'));
        }
        if (($response['status_code'] ?? null) !== 20000 || ($task['status_code'] ?? null) !== 20100 || empty($task['id'])) {
            throw new RuntimeException('DataForSEO submission response was incomplete; task acceptance is unknown.');
        }

        return ['id' => $task['id'], 'cost' => $task['cost'] ?? 0, 'status' => $task['status_message'] ?? 'Task Created'];
    }

    /** @return array<string, mixed>|null */
    public function result(string $taskId): ?array
    {
        $response = $this->client()->get('https://api.dataforseo.com/v3/serp/google/organic/task_get/advanced/'.rawurlencode($taskId))->throw()->json();
        $task = $response['tasks'][0] ?? null;

        if (($response['status_code'] ?? null) !== 20000 || $task === null) {
            throw new RuntimeException('DataForSEO result failed: '.($response['status_message'] ?? 'unknown error'));
        }

        if (! in_array($task['status_code'] ?? null, [20000, 20100, 20200], true)) {
            throw new RuntimeException('DataForSEO task failed: '.($task['status_message'] ?? 'unknown error'));
        }

        if (in_array($task['status_code'] ?? null, [20100, 20200], true)) {
            return null;
        }
        if (empty($task['result'])) {
            throw new RuntimeException('DataForSEO task reports completion without a usable result.');
        }

        return $task;
    }

    /** @return array<int, array{id: string, tag: string}> */
    public function readyTasks(): array
    {
        $response = $this->client()->get('https://api.dataforseo.com/v3/serp/google/organic/tasks_ready')->throw()->json();
        if (($response['status_code'] ?? null) !== 20000) {
            throw new RuntimeException('DataForSEO ready tasks request failed: '.($response['status_message'] ?? 'unknown error'));
        }

        return collect($response['tasks'][0]['result'] ?? [])->filter(fn ($task) => isset($task['id'], $task['tag']))->map(fn ($task) => ['id' => $task['id'], 'tag' => $task['tag']])->values()->all();
    }

    private function client(): PendingRequest
    {
        $login = config('rankpulse.dataforseo_login');
        $password = config('rankpulse.dataforseo_password');

        if (! is_string($login) || $login === '' || ! is_string($password) || $password === '') {
            throw new RuntimeException('DataForSEO credentials are not configured.');
        }

        return Http::withBasicAuth($login, $password)->acceptJson()->timeout(20);
    }
}
