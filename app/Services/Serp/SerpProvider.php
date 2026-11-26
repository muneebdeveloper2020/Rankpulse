<?php

namespace App\Services\Serp;

interface SerpProvider
{
    /** @param array<string, mixed> $request @return array<string, mixed> */
    public function submit(array $request): array;

    /** @return array<string, mixed>|null */
    public function result(string $taskId): ?array;

    /** @return array<int, array{id: string, tag: string}> */
    public function readyTasks(): array;
}
