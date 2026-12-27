<?php

use App\Models\AiDocument;
use App\Models\User;

it('lists only the documents of the logged-in user', function (array $filters): void {
    $user = User::factory()->create();
    $own = AiDocument::factory()->for($user)->create(['status' => 'ready_for_review']);
    AiDocument::factory()->for(User::factory())->create(['status' => 'ready_for_review']);

    $response = $this->actingAs($user)
        ->getJson(route('api.v1.documents.index', $filters))
        ->assertOk();

    expect(collect($response->json('data'))->pluck('id')->all())->toBe([$own->id]);
})->with([
    'no filter' => [[]],
    'status filter' => [['status' => 'ready_for_review']],
]);
