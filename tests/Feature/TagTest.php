<?php

namespace Tests\Feature;

use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\AuthorizesResourceCrud;
use Tests\Feature\Concerns\AuthorizesResourceCrudForUnverifiedUsers;
use Tests\Feature\Concerns\TestsNamedResourceCrud;
use Tests\TestCase;

class TagTest extends TestCase
{
    use AuthorizesResourceCrud;
    use AuthorizesResourceCrudForUnverifiedUsers;
    use RefreshDatabase;
    use TestsNamedResourceCrud;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setBaseRoute('tags');
        $this->setBaseModel(Tag::class);
    }

    /**
     * Delete moved to TagApiController (api.v1.tags.destroy) - the web destroy route/action
     * was removed as dead code (T-02, frontend unification). See TagApiControllerTest for
     * delete behavior coverage.
     */
    protected function resourceAuthSupportsDestroy(): bool
    {
        return false;
    }
}
