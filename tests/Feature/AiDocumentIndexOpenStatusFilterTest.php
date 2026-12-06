<?php

use App\Enums\AiDocumentStatus;
use App\Models\AiDocument;
use App\Models\User;

it('lists only non-terminal documents for the unprocessed status filter', function (): void {
    $user = User::factory()->create();

    $open = collect(AiDocumentStatus::cases())
        ->reject(fn (AiDocumentStatus $status): bool => in_array($status, AiDocumentStatus::terminal(), true))
        ->map(fn (AiDocumentStatus $status): int => AiDocument::factory()->for($user)->create(['status' => $status])->id);

    foreach (AiDocumentStatus::terminal() as $status) {
        AiDocument::factory()->for($user)->create(['status' => $status]);
    }

    $response = $this->actingAs($user)
        ->getJson(route('api.v1.documents.index', ['status' => 'unprocessed', 'per_page' => 100]))
        ->assertOk();

    expect(collect($response->json('data'))->pluck('id')->sort()->values()->all())
        ->toBe($open->sort()->values()->all());
});
