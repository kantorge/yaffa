<?php

use App\Models\AccountEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

it('redirects the payee create page to the payee list modal', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('account-entity.create', ['type' => 'payee']))
        ->assertRedirectToRoute('account-entity.index', ['type' => 'payee', 'create' => 1]);
});

it('redirects the payee edit page to the payee list modal', function () {
    $user = User::factory()->create();
    $payee = AccountEntity::factory()->asPayee($user)->create();

    $this->actingAs($user)
        ->get(route('account-entity.edit', ['account_entity' => $payee->id]))
        ->assertRedirectToRoute('account-entity.index', ['type' => 'payee', 'edit' => $payee->id]);
});

it('forbids editing another user\'s payee before redirecting', function () {
    $payee = AccountEntity::factory()->asPayee(User::factory()->create())->create();

    $this->actingAs(User::factory()->create());

    $this->get(route('account-entity.edit', ['account_entity' => $payee->id]))
        ->assertForbidden();
});

it('has no web routes that write accounts or payees', function () {
    expect(Route::has('account-entity.store'))->toBeFalse()
        ->and(Route::has('account-entity.update'))->toBeFalse();
});
