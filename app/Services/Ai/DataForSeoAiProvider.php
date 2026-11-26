<?php

namespace App\Services\Ai;

use App\Services\Serp\ProviderSubmissionRejected;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

class DataForSeoAiProvider implements AiProvider
{
    public function submit(string $platform, array $request): array
    {
        $response = $this->client()->post($this->endpoint($platform).'/task_post', [$request]);
        if ($response->clientError()) {
            throw new ProviderSubmissionRejected('DataForSEO rejected AI task: HTTP '.$response->status());
        }
        $json = $response->throw()->json();
        $task = $json['tasks'][0] ?? null;
        if (isset($json['status_code']) && $json['status_code'] !== 20000) {
            throw new ProviderSubmissionRejected('DataForSEO rejected AI task: '.($task['status_message'] ?? $json['status_message'] ?? 'unknown error'));
        }
        if (isset($task['status_code']) && $task['status_code'] !== 20100) {
            throw new ProviderSubmissionRejected('DataForSEO rejected AI task: '.($task['status_message'] ?? 'unknown error'));
        }
        if (($json['status_code'] ?? null) !== 20000 || ($task['status_code'] ?? null) !== 20100 || empty($task['id'])) {
            throw new RuntimeException('DataForSEO AI submission response was incomplete; task acceptance is unknown.');
        }

        return ['id' => (string) $task['id'], 'cost' => (float) ($task['cost'] ?? 0), 'status' => (string) ($task['status_message'] ?? 'Task Created')];
    }

    public function result(string $platform, string $taskId): ?array
    {
        $json = $this->client()->get($this->endpoint($platform).'/task_get/advanced/'.rawurlencode($taskId))->throw()->json();
        $task = $json['tasks'][0] ?? null;
        if (($json['status_code'] ?? null) !== 20000 || ! is_array($task)) {
            throw new RuntimeException('DataForSEO AI result failed: '.($json['status_message'] ?? 'unknown error'));
        }
        if (in_array($task['status_code'] ?? null, [20100, 20200], true)) {
            return null;
        }
        if (($task['status_code'] ?? null) !== 20000 || empty($task['result'])) {
            throw new RuntimeException('DataForSEO AI task failed or has no usable result: '.($task['status_message'] ?? 'unknown error'));
        }

        return $task;
    }

    public function readyTasks(string $platform): array
    {
        $json = $this->client()->get($this->endpoint($platform).'/tasks_ready')->throw()->json();
        if (($json['status_code'] ?? null) !== 20000) {
            throw new RuntimeException('DataForSEO AI ready tasks request failed.');
        }

        return collect($json['tasks'][0]['result'] ?? [])->filter(fn ($task) => isset($task['id'], $task['tag']))
            ->map(fn ($task) => ['id' => (string) $task['id'], 'tag' => (string) $task['tag']])->values()->all();
    }

    private function endpoint(string $platform): string
    {
        $name = match ($platform) {
            'chat_gpt' => 'chat_gpt',
            'gemini' => 'gemini',
            default => throw new InvalidArgumentException('Unsupported AI platform.'),
        };

        return 'https://api.dataforseo.com/v3/ai_optimization/'.$name.'/llm_scraper';
    }

    private function client(): PendingRequest
    {
        $login = config('rankpulse.dataforseo_login');
        $password = config('rankpulse.dataforseo_password');
        if (! is_string($login) || $login === '' || ! is_string($password) || $password === '') {
            throw new RuntimeException('DataForSEO credentials are not configured.');
        }

        return Http::withBasicAuth($login, $password)->acceptJson()->timeout(25);
    }
}
