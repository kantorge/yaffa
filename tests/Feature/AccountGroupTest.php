<?php

namespace Tests\Feature;

use App\Models\AccountGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\AuthorizesResourceCrud;
use Tests\Feature\Concerns\AuthorizesResourceCrudForUnverifiedUsers;
use Tests\Feature\Concerns\TestsNamedResourceCrud;
use Tests\TestCase;

class AccountGroupTest extends TestCase
{
    use AuthorizesResourceCrud;
    use AuthorizesResourceCrudForUnverifiedUsers;
    use RefreshDatabase;
    use TestsNamedResourceCrud;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setBaseRoute('account-groups');
        $this->setBaseModel(AccountGroup::class);
    }

    /**
     * Delete moved to AccountGroupApiController (api.v1.account-groups.destroy) - the web
     * destroy route/action was removed as dead code. See AccountGroupApiControllerTest for
     * delete behavior coverage.
     */
    protected function resourceAuthSupportsDestroy(): bool
    {
        return false;
    }
}
