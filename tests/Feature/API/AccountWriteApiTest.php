<?php

use App\Models\AccountEntity;
use App\Models\AccountGroup;
use App\Models\Currency;
use App\Models\FileImportProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->account = AccountEntity::factory()->asAccount($this->user)->create();
    $this->actingAs($this->user);
});

it('returns only the choices the user can save an account with', function () {
    $other = User::factory()->create();
    AccountGroup::factory()->for($other)->create();
    Currency::factory()->for($other)->create();
    $own = FileImportProfile::factory()->create(['user_id' => $this->user->id, 'type' => 'user']);
    $foreign = FileImportProfile::factory()->create(['user_id' => $other->id, 'type' => 'user']);

    $options = $this->getJson(route('api.v1.accounts.form-options'))->assertOk()->json();

    expect(array_column($options['account_groups'], 'id'))->toEqualCanonicalizing($this->user->accountGroups()->pluck('id')->all())
        ->and(array_column($options['currencies'], 'id'))->toEqualCanonicalizing($this->user->currencies()->pluck('id')->all())
        ->and(array_column($options['file_import_profiles'], 'id'))->toContain($own->id)->not->toContain($foreign->id);
});

it('refuses to update another user\'s account', function () {
    $foreign = AccountEntity::factory()->asAccount(User::factory()->create())->create();

    $this->patchJson(route('api.v1.accounts.update', $foreign), [])->assertForbidden();
});

it('refuses payees', function () {
    $payee = AccountEntity::factory()->asPayee($this->user)->create();
    $data = ['name' => 'Not an account', 'active' => 1, 'config_type' => 'payee', 'config' => ['category_id' => null]];

    $this->postJson(route('api.v1.accounts.store'), $data)->assertUnprocessable()->assertJsonValidationErrors('config_type');
    $this->patchJson(route('api.v1.accounts.update', $this->account), $data)->assertUnprocessable()->assertJsonValidationErrors('config_type');
    $this->patchJson(route('api.v1.accounts.update', $payee), $data)->assertBadRequest();

    expect(AccountEntity::where('name', 'Not an account')->exists())->toBeFalse();
});

it('keeps the message that sent the user to add an account through both redirects', function () {
    $this->account->update(['active' => false]);

    $this->get(route('transaction.create', ['type' => 'standard']))
        ->assertRedirectToRoute('account-entity.create', ['type' => 'account']);
    $this->get(route('account-entity.create', ['type' => 'account']))
        ->assertRedirectToRoute('account-entity.index', ['type' => 'account', 'create' => 1])
        ->assertSessionHas('notification_collection');
});
