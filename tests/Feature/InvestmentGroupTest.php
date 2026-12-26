<?php

namespace Tests\Feature;

use App\Models\InvestmentGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\AuthorizesResourceCrud;
use Tests\Feature\Concerns\AuthorizesResourceCrudForUnverifiedUsers;
use Tests\Feature\Concerns\TestsNamedResourceCrud;
use Tests\TestCase;

class InvestmentGroupTest extends TestCase
{
    use AuthorizesResourceCrud;
    use AuthorizesResourceCrudForUnverifiedUsers;
    use RefreshDatabase;
    use TestsNamedResourceCrud;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setBaseRoute('investment-groups');
        $this->setBaseModel(InvestmentGroup::class);
    }

    /**
     * Delete moved to InvestmentGroupApiController (api.v1.investment-groups.destroy) - the
     * web destroy route/action was removed as dead code. See InvestmentGroupApiControllerTest
     * for delete behavior coverage.
     */
    protected function resourceAuthSupportsDestroy(): bool
    {
        return false;
    }
}
