<?php

use App\Models\Account;
use App\Models\AccountEntity;
use App\Models\FileImportProfile;
use App\Models\User;

beforeEach(function () {
    $this->user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($this->user);
});

it('selects a never used import target account, with its preferred profile', function () {
    $profile = FileImportProfile::factory()->qif()->for($this->user)->create();
    $template = $this->user->accounts()->with('config')->orderBy('id')->firstOrFail()->config;

    $create = fn (string $name, bool $active, ?int $profileId) => AccountEntity::factory()
        ->for($this->user)
        ->for(
            Account::factory()->withUser($this->user)->create([
                'account_group_id' => $template->account_group_id,
                'currency_id' => $template->currency_id,
                'preferred_file_import_profile_id' => $profileId,
            ]),
            'config'
        )
        ->create(['name' => $name, 'active' => $active]);

    $account = $create('Zebra unused account', true, $profile->id);
    $create('Zebra closed account', false, null);
    $other = $this->user->accounts()->active()->whereKeyNot($account->id)->orderBy('id')->firstOrFail();

    $page = visit(route('import.index'));

    $this->searchTomSelect($page, 'target-account', 'zebra');
    // Inactive accounts are not offered
    $page->assertScript("document.querySelectorAll('#target-account-ts-dropdown [data-selectable]').length", 1);

    // Hold back the account details request, to observe the page while it is pending
    $page->script(<<<'JS'
        () => {
            const held = new Promise((resolve) => (window.releaseAccount = resolve));
            window.axios.interceptors.request.use(async (config) => {
                if (/\/api\/v1\/accounts\/\d+$/.test(config.url)) {
                    await held;
                }
                return config;
            });
        }
    JS);

    $this->chooseTomSelectOption($page, 'target-account', 'zebra', $account->name);

    // With a file chosen, only the pending account keeps the upload blocked
    $page->script(<<<'JS'
        () => {
            const files = new DataTransfer();
            files.items.add(new File(['!Type:Bank\nD01/15/2026\nT-12.50\nPSample shop\n^\n'], 'sample.qif'));
            const input = document.querySelector('#import-file');
            input.files = files.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }
    JS);
    $uploadDisabled = "[...document.querySelectorAll('button[type=submit]')].find((b) => b.textContent.includes('Upload and parse')).disabled";

    // A profile picked now would be overwritten once the account arrives, so it cannot be picked
    $this->waitUntil($page, "document.querySelector('#qif-profile-select').disabled");
    $this->waitUntil($page, $uploadDisabled);
    $page->script('() => window.releaseAccount()');
    $this->waitUntil($page, "!document.querySelector('#qif-profile-select').disabled");
    $this->waitUntil($page, "!({$uploadDisabled})");

    $this->waitUntil($page, "document.querySelector('#qif-profile-select').value === '{$profile->id}'");

    // Parse the file, then cancel an account change: the dropdown must go back to the account of the drafts
    $page->click('Upload and parse');
    $this->waitForTextIn($page, '#app', 'Sample shop');

    $this->chooseTomSelectOption($page, 'target-account', $other->name, $other->name);
    $this->waitUntil($page, "document.querySelector('.swal2-cancel')");
    $page->click('.swal2-cancel');

    $this->assertTomSelectValues($page, 'target-account', [$account->id]);
    $this->waitForTextIn($page, '#app', 'Sample shop');
    $page->assertNoJavaScriptErrors();
});
