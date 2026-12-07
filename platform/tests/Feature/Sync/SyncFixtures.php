<?php

namespace Tests\Feature\Sync;

use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Tables\TablesFixtures;

trait SyncFixtures
{
    use TablesFixtures;

    /** One queued item, exactly as offline.js sends it (one action per push). */
    protected function push(string $type, array $payload, ?string $clientId = null, array $extra = []): TestResponse
    {
        Cache::flush(); // the API rate limit is not under test here

        return $this->nextRequest()->spa()->postJson('/api/v1/sync/push', ['_csrf' => 'ignored-in-tests', 'actions' => [array_merge([
            'client_id' => $clientId ?? $this->key(), 'type' => $type, 'payload' => $payload, 'created_at' => '2026-12-07T08:00:00.000Z',
        ], $extra)]]);
    }

    /** @return array{status: string, client_id: string, message: string, ref?: array<string, mixed>} */
    protected function pushResult(string $type, array $payload, ?string $clientId = null): array
    {
        return $this->push($type, $payload, $clientId)->assertOk()->assertJsonPath('ok', true)->json('results.0');
    }

    protected function snapshot(): array
    {
        Cache::flush();

        return $this->nextRequest()->spa()->getJson('/api/v1/sync/data')->assertOk()->json();
    }
}
