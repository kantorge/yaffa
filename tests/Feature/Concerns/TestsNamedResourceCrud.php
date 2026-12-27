<?php

namespace Tests\Feature\Concerns;

use App\Models\User;

/**
 * Shared web CRUD tests for simple resources that only have a name and an active flag, and whose
 * views are named after the base route (e.g. tags.index, tags.form).
 *
 * The consuming TestCase must call setBaseRoute()/setBaseModel() in setUp() as usual.
 */
trait TestsNamedResourceCrud
{
    public function test_user_can_view_the_list_and_the_forms(): void
    {
        $user = User::factory()->create();
        $resource = $this->createForUser($user, $this->base_model);

        $this->actingAs($user);
        $this->get(route("{$this->base_route}.index"))->assertOk()->assertViewIs("{$this->base_route}.index");
        $this->get(route("{$this->base_route}.create"))->assertOk()->assertViewIs("{$this->base_route}.form");
        $this->get(route("{$this->base_route}.edit", $resource))->assertOk()->assertViewIs("{$this->base_route}.form");
    }

    public function test_user_can_create_a_resource(): void
    {
        $this->assertCreateForUser(User::factory()->create());
    }

    public function test_user_cannot_save_a_resource_without_a_name(): void
    {
        $user = User::factory()->create();
        $resource = $this->createForUser($user, $this->base_model);

        $this->actingAs($user);
        $this->postJson(route("{$this->base_route}.store"), ['name' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
        $this->patchJson(route("{$this->base_route}.update", $resource), ['id' => $resource->id, 'name' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    public function test_user_can_update_a_resource(): void
    {
        $user = User::factory()->create();
        $resource = $this->createForUser($user, $this->base_model, ['name' => 'Old name']);

        $this->actingAs($user)
            ->patchJson(route("{$this->base_route}.update", $resource), ['id' => $resource->id, 'name' => 'New name'])
            ->assertRedirectToRoute("{$this->base_route}.index");

        $this->assertDatabaseHas($resource->getTable(), ['id' => $resource->id, 'name' => 'New name']);
        $this->assertTrue(collect(session('notification_collection'))->containsStrict('type', 'success'));
    }
}
