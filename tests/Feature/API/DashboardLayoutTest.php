<?php

use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

const DISMISSED_FLAG = 'dismissOnboardingWidgetDashboard';

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->save = fn (mixed $layout, array $extra = []) => $this->actingAs($this->user)
        ->putJson(route('api.v1.users.me.dashboard-layout'), ['layout' => $layout, ...$extra]);
});

it('saves the layout of the current user only, in the given order', function () {
    $other = User::factory()->create();
    $layout = [
        ['type' => 'categoryWaterfall', 'x' => 5, 'w' => 7],
        ['type' => 'accountBalance', 'x' => 0, 'w' => 5],
    ];

    ($this->save)($layout)->assertOk()->assertExactJson(['layout' => $layout]);

    expect($this->user->fresh()->dashboard_layout)->toEqual($layout)
        ->and($other->fresh()->dashboard_layout)->toBeNull();
});

it('keeps an empty dashboard apart from the default one', function () {
    ($this->save)([])->assertOk();
    expect($this->user->fresh()->dashboard_layout)->toBe([]);

    ($this->save)(null)->assertOk();
    expect($this->user->fresh()->dashboard_layout)->toBeNull();
});

it('stores the known keys only', function () {
    ($this->save)([['type' => 'accountBalance', 'x' => '0', 'w' => 5, 'h' => 3, 'note' => 'x']])->assertOk();

    expect($this->user->fresh()->dashboard_layout)->toEqual([['type' => 'accountBalance', 'x' => 0, 'w' => 5]]);
});

it('refuses an invalid layout', function (mixed $layout, string $error) {
    ($this->save)($layout)->assertUnprocessable()->assertJsonValidationErrors($error);

    expect($this->user->fresh()->dashboard_layout)->toBeNull();
})->with([
    'not a list' => [['a' => ['type' => 'one', 'x' => 0, 'w' => 5]], 'layout'],
    'text' => ['text', 'layout'],
    'item is not an array' => [['one'], 'layout.0'],
    'duplicate type' => [[['type' => 'one', 'x' => 0, 'w' => 5], ['type' => 'one', 'x' => 5, 'w' => 5]], 'layout.0.type'],
    'markup in type' => [[['type' => '<b>', 'x' => 0, 'w' => 5]], 'layout.0.type'],
    'missing type' => [[['x' => 0, 'w' => 5]], 'layout.0.type'],
    'column out of range' => [[['type' => 'one', 'x' => 12, 'w' => 1]], 'layout.0.x'],
    'no width' => [[['type' => 'one', 'x' => 0, 'w' => 0]], 'layout.0.w'],
    'too wide for its column' => [[['type' => 'one', 'x' => 6, 'w' => 7]], 'layout.0'],
    'too many widgets' => [array_map(fn (int $i) => ['type' => "w{$i}", 'x' => 0, 'w' => 5], range(1, 51)), 'layout'],
]);

it('requires the layout key', function () {
    $this->actingAs($this->user)
        ->putJson(route('api.v1.users.me.dashboard-layout'))
        ->assertJsonValidationErrors('layout');
});

it('undoes the dismissal of the onboarding card only if asked to', function () {
    $this->user->flag(DISMISSED_FLAG);
    $layout = [['type' => 'onboarding', 'x' => 0, 'w' => 5]];

    // E.g. a tab that was opened before the card was dismissed
    ($this->save)($layout)->assertOk();
    ($this->save)($layout, ['restore_onboarding' => false])->assertOk();
    ($this->save)($layout, ['restore_onboarding' => 'maybe'])->assertJsonValidationErrors('restore_onboarding');
    expect($this->user->hasFlag(DISMISSED_FLAG))->toBeTrue();

    ($this->save)($layout, ['restore_onboarding' => true])->assertOk();
    expect($this->user->hasFlag(DISMISSED_FLAG))->toBeFalse();
});

it('does not save the layout if the dismissal cannot be undone', function () {
    $this->user->flag(DISMISSED_FLAG);
    DB::listen(function (QueryExecuted $query): void {
        throw_if(preg_match('/^delete from .?flags/i', $query->sql), RuntimeException::class);
    });

    ($this->save)([['type' => 'onboarding', 'x' => 0, 'w' => 5]], ['restore_onboarding' => true])->assertServerError();

    expect($this->user->fresh()->dashboard_layout)->toBeNull()
        ->and($this->user->hasFlag(DISMISSED_FLAG))->toBeTrue();
});

it('passes the dashboard settings to the page', function () {
    $layout = [['type' => 'accountBalance', 'x' => 0, 'w' => 5]];
    $this->user->forceFill(['dashboard_layout' => $layout])->save();
    $this->user->flag(DISMISSED_FLAG)->flag('dashboardWidgetSeen-thisMonth')->flag('somethingElse');

    $content = $this->actingAs($this->user)->get(route('home'))->assertOk()->getContent();

    preg_match('/window\.dashboard = (\{.+?\});/', $content, $matches);
    expect(json_decode($matches[1] ?? '', true))->toEqual([
        'layout' => $layout,
        'onboardingDismissed' => true,
        'hasAiProvider' => false,
        'hasTagRequiredCategories' => false,
        'seenWidgets' => ['thisMonth'],
    ]);
});

it('requires login and a verified email address for the dashboard', function () {
    $this->get(route('home'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create(['email_verified_at' => null]))
        ->get(route('home'))
        ->assertRedirect(route('verification.notice'));
});
