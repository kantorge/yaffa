<?php

use App\Models\User;
use Illuminate\Support\Carbon;

it('keeps a token created with a date-only expiry valid through the end of that day', function () {
    $date = Carbon::now()->addDays(10)->toDateString();

    $response = $this->actingAs(User::factory()->create())
        ->postJson(route('api.v1.users.me.tokens.store'), [
            'name' => 'My script',
            'abilities' => ['read'],
            'expires_at' => $date,
        ])
        ->assertCreated();

    expect(Carbon::parse($response->json('expires_at'))->timezone(config('app.timezone'))->toDateTimeString())
        ->toBe("{$date} 23:59:59");
});

it('keeps an explicit expiry time as given', function () {
    $expiresAt = Carbon::now()->addDays(10)->setTime(15, 30);

    $response = $this->actingAs(User::factory()->create())
        ->postJson(route('api.v1.users.me.tokens.store'), [
            'name' => 'My script',
            'abilities' => ['read'],
            'expires_at' => $expiresAt->toDateTimeString(),
        ])
        ->assertCreated();

    expect(Carbon::parse($response->json('expires_at'))->timezone(config('app.timezone'))->toDateTimeString())
        ->toBe($expiresAt->toDateTimeString());
});
