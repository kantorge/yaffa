<?php

use App\Enums\Theme;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** A user from before themes existed */
function userWithoutTheme(): User
{
    $user = User::factory()->create();
    DB::table('users')->where('id', $user->id)->update(['theme' => null]);

    return $user->fresh();
}

it('gives new users the modern theme in the color mode of their system', function () {
    $user = User::factory()->create();

    expect($user->fresh()->theme)->toBe(Theme::ModernSystem);
    $this->actingAs($user->fresh())->get(route('home'))
        ->assertSee('data-theme-look="modern" data-theme-mode="system"', false)
        ->assertDontSee('data-theme-unset >', false);
});

it('keeps the classic theme for users who have not chosen one', function () {
    $user = userWithoutTheme();

    expect($user->theme)->toBeNull();
    $this->actingAs($user)->get(route('home'))
        ->assertSee('data-theme-look="classic" data-theme-mode="light"', false)
        ->assertSee('data-theme-unset >', false);
});

it('saves the theme of the current user only', function (Theme $theme) {
    [$user, $other] = [userWithoutTheme(), userWithoutTheme()];

    $this->actingAs($user)->putJson(route('api.v1.users.me.theme'), ['theme' => $theme->value])
        ->assertOk()
        ->assertExactJson(['theme' => $theme->value])
        ->assertPlainCookie(Theme::COOKIE, $theme->value);

    expect($user->fresh()->theme)->toBe($theme)
        ->and($other->fresh()->theme)->toBeNull();
})->with(Theme::cases());

it('refuses an unknown theme', function (mixed $theme) {
    $user = User::factory()->create();

    $this->actingAs($user)->putJson(route('api.v1.users.me.theme'), ['theme' => $theme])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('theme');

    expect($user->fresh()->theme)->toBe(Theme::ModernSystem);
})->with(['unknown' => 'neon', 'empty' => '', 'missing' => null, 'array' => [['modern-dark']]]);

it('shows the login page in the last theme chosen in the browser, modern by default', function (?string $cookie, string $expected) {
    if ($cookie !== null) {
        $this->withUnencryptedCookie(Theme::COOKIE, $cookie);
    }

    $this->get(route('login'))->assertOk()->assertSee($expected, false);
})->with([
    'no choice' => [null, 'data-theme-look="modern" data-theme-mode="system"'],
    'classic dark' => ['classic-dark', 'data-theme-look="classic" data-theme-mode="dark"'],
    'unknown value' => ['"><script>', 'data-theme-look="modern" data-theme-mode="system"'],
]);
