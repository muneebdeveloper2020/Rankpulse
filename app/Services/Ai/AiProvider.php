<?php

namespace App\Services\Ai;

interface AiProvider
{
    /** @return array{id: string, cost: float, status: string} */
    public function submit(string $platform, array $request): array;

    /** @return array<string, mixed>|null */
    public function result(string $platform, string $taskId): ?array;

    /** @return array<int, array{id: string, tag: string}> */
    public function readyTasks(string $platform): array;
}
