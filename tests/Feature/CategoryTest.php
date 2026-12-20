<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Response;
use Tests\Feature\Concerns\AuthorizesResourceCrud;
use Tests\TestCase;

class CategoryTest extends TestCase
{
    use AuthorizesResourceCrud;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setBaseRoute('categories');
        $this->setBaseModel(Category::class);
    }

    /**
     * Delete moved to CategoryApiController (api.v1.categories.destroy) - the web destroy
     * route/action was removed as dead code. See CategoryApiControllerTest for delete
     * behavior coverage.
     */
    protected function resourceAuthSupportsDestroy(): bool
    {
        return false;
    }

    public function test_user_can_view_list_of_categories(): void
    {
        $user = User::factory()->create();
        Category::factory()->for($user)->count(5)->create();

        $response = $this->actingAs($user)->get(route("{$this->base_route}.index"));

        $response->assertStatus(200);
        $response->assertViewIs("{$this->base_route}.index");
    }

    public function test_category_query_returns_first_and_last_regular_transaction_dates(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->for($user)->create();

        $earliestRegularTransaction = Transaction::factory()->deposit($user)->create([
            'date' => '2024-01-10',
            'schedule' => false,
        ]);
        $latestRegularTransaction = Transaction::factory()->deposit($user)->create([
            'date' => '2024-03-15',
            'schedule' => false,
        ]);
        $scheduledTransaction = Transaction::factory()->deposit($user)->create([
            'date' => '2023-01-01',
            'schedule' => true,
        ]);

        foreach (
            [
                $earliestRegularTransaction,
                $latestRegularTransaction,
                $scheduledTransaction,
            ] as $transaction
        ) {
            $transaction->transactionItems()->firstOrFail()->update([
                'category_id' => $category->id,
            ]);
        }

        $categoryWithDates = $user->categories()
            ->withCount([
                'transaction as transactions_count_regular' => function (Builder $query): void {
                    $query->selectRaw('COUNT(DISTINCT transactions.id)')
                        ->where('transactions.schedule', false);
                },
                'transaction as transactions_count_with_schedule' => function (Builder $query): void {
                    $query->selectRaw('COUNT(DISTINCT transactions.id)')
                        ->where('transactions.schedule', true);
                },
            ])
            ->withMin([
                'transaction as transactions_min_date' => function (Builder $query): void {
                    $query->where('transactions.schedule', false);
                },
            ], 'date')
            ->withMax([
                'transaction as transactions_max_date' => function (Builder $query): void {
                    $query->where('transactions.schedule', false);
                },
            ], 'date')
            ->findOrFail($category->id);

        $this->assertSame(2, $categoryWithDates->transactions_count_regular);
        $this->assertSame(1, $categoryWithDates->transactions_count_with_schedule);
        $this->assertSame('2024-01-10', Carbon::parse($categoryWithDates->transactions_min_date)->toDateString());
        $this->assertSame('2024-03-15', Carbon::parse($categoryWithDates->transactions_max_date)->toDateString());
    }

    public function test_user_cannot_create_a_category_with_missing_data(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->postJson(
                route("{$this->base_route}.store"),
                [
                    'name' => '',
                    'active' => 1,
                    'parent_id' => null,
                ]
            );
        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name']);
    }

    public function test_user_can_access_create_form(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get(route("{$this->base_route}.create"));

        $response->assertStatus(Response::HTTP_OK);
        $response->assertViewIs("{$this->base_route}.form");
    }

    public function test_user_can_create_a_category(): void
    {
        $user = User::factory()->create();

        $this->assertCreateForUser($user);
    }

    public function test_user_can_create_a_category_with_optional_description(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->postJson(
                route("{$this->base_route}.store"),
                [
                    'name' => 'Category with description',
                    'active' => 1,
                    'parent_id' => null,
                    'default_aggregation' => 'month',
                    'description' => "line one\nline two",
                ]
            );

        $response->assertRedirectToRoute("{$this->base_route}.index");
        $this->assertDatabaseHas('categories', [
            'user_id' => $user->id,
            'name' => 'Category with description',
            'description' => "line one\nline two",
        ]);
    }

    public function test_user_can_edit_an_existing_category(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->for($user)->create();

        $response = $this
            ->actingAs($user)
            ->get(
                route(
                    "{$this->base_route}.edit",
                    $category->id
                )
            );

        $response->assertStatus(200);
        $response->assertViewIs("{$this->base_route}.form");
    }

    public function test_user_cannot_update_a_category_with_missing_data(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->for($user)->create();

        $response = $this
            ->actingAs($user)
            ->patchJson(
                route(
                    "{$this->base_route}.update",
                    $category->id
                ),
                [
                    'name' => '',
                    'active' => $category->active,
                    'parent_id' => $category->parent_id,
                ]
            );

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name']);
    }

    public function test_user_can_update_a_category_with_proper_data(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->for($user)->create();

        $attributes = Category::factory()->for($user)->raw();

        $response = $this
            ->actingAs($user)
            ->patchJson(
                route(
                    "{$this->base_route}.update",
                    $category->id
                ),
                [
                    'name' => $attributes['name'],
                    'active' => $category->active,
                    'parent_id' => $category->parent_id,
                    'default_aggregation' => 'month',
                ]
            );

        $response->assertRedirectToRoute("{$this->base_route}.index");
        $notifications = session('notification_collection');
        $successNotificationExists = collect($notifications)
            ->contains(fn ($notification) => $notification['type'] === 'success');
        $this->assertTrue($successNotificationExists);
    }

    public function test_user_can_update_a_category_description(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->for($user)->create([
            'description' => null,
        ]);

        $response = $this
            ->actingAs($user)
            ->patchJson(
                route("{$this->base_route}.update", $category->id),
                [
                    'name' => $category->name,
                    'active' => $category->active,
                    'parent_id' => $category->parent_id,
                    'default_aggregation' => 'month',
                    'description' => "updated description\nsecond line",
                ]
            );

        $response->assertRedirectToRoute("{$this->base_route}.index");
        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'description' => "updated description\nsecond line",
        ]);
    }

    public function test_user_cannot_open_merge_form_for_other_users_category(): void
    {
        $sourceOwner = User::factory()->create();
        $category = Category::factory()->for($sourceOwner)->create();
        $otherUser = User::factory()->create();

        $this->actingAs($otherUser)
            ->get(route('categories.merge.form', ['categorySource' => $category->id]))
            ->assertStatus(Response::HTTP_FORBIDDEN);
    }

    public function test_user_cannot_merge_other_users_category(): void
    {
        $sourceOwner = User::factory()->create();
        $targetOwner = User::factory()->create();

        $foreignCategory = Category::factory()->for($sourceOwner)->create();
        $ownCategory = Category::factory()->for($targetOwner)->create();

        $response = $this->actingAs($targetOwner)
            ->postJson(route('categories.merge.submit'), [
                'category_source' => $foreignCategory->id,
                'category_target' => $ownCategory->id,
                'action' => 'close',
            ]);

        $response->assertStatus(Response::HTTP_UNPROCESSABLE_ENTITY);
        $response->assertJsonValidationErrors(['category_source']);
    }

    /**
     * Various tests to validate the CategoryRequest
     */
    public function test_the_name_must_unique_among_parent_categories(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        /** @var Category $category */
        $category = Category::factory()->for($user)->create();

        $response = $this
            ->actingAs($user)
            ->postJson(
                route("{$this->base_route}.store"),
                [
                    'name' => $category->name,
                    'active' => 1,
                    'parent_id' => null,
                ]
            );

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name']);

        $response = $this
            ->actingAs($user)
            ->postJson(
                route("{$this->base_route}.store"),
                [
                    'name' => $category->name . '2',
                    'active' => 1,
                    'parent_id' => $category->parent_id,
                    'default_aggregation' => 'month',
                ]
            );

        $response->assertStatus(302);
        $this->assertDatabaseHas('categories', ['name' => $category->name . '2']);
    }

    public function test_the_name_must_be_unique_within_the_same_parent(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        /** @var Category $parentCategory */
        $parentCategory = Category::factory()
            ->for($user)
            ->create([
                'parent_id' => null,
            ]);
        /** @var Category $category */
        $category = Category::factory()
            ->for($user)
            ->create([
                'parent_id' => $parentCategory->id,
            ]);

        $response = $this
            ->actingAs($user)
            ->postJson(
                route("{$this->base_route}.store"),
                [
                    'name' => $category->name,
                    'active' => 1,
                    'parent_id' => $category->parent_id,
                    'default_aggregation' => 'month',
                ]
            );

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name']);

        $response = $this
            ->actingAs($user)
            ->postJson(
                route("{$this->base_route}.store"),
                [
                    'name' => $category->name . '2',
                    'active' => 1,
                    'parent_id' => $category->parent_id,
                    'default_aggregation' => 'month',
                ]
            );

        $response->assertStatus(302);
        $this->assertDatabaseHas('categories', [
            'name' => $category->name . '2',
            'parent_id' => $category->parent_id,
        ]);
    }

    public function test_user_cannot_set_category_as_its_own_parent(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->for($user)->create();

        $response = $this
            ->actingAs($user)
            ->patchJson(
                route("{$this->base_route}.update", $category->id),
                [
                    'name' => $category->name,
                    'active' => $category->active,
                    'parent_id' => $category->id,
                    'default_aggregation' => 'month',
                ]
            );

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['parent_id']);
    }

    public function test_user_cannot_create_parent_cycle_between_categories(): void
    {
        $user = User::factory()->create();
        $categoryA = Category::factory()->for($user)->create();
        $categoryB = Category::factory()->for($user)->create([
            'parent_id' => $categoryA->id,
        ]);

        $response = $this
            ->actingAs($user)
            ->patchJson(
                route("{$this->base_route}.update", $categoryA->id),
                [
                    'name' => $categoryA->name,
                    'active' => $categoryA->active,
                    'parent_id' => $categoryB->id,
                    'default_aggregation' => 'month',
                ]
            );

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['parent_id']);
    }

    public function test_category_form_lists_parents_alphabetically(): void
    {
        $user = User::factory()->create();
        foreach (['Zoo', 'Apple', 'Mango'] as $name) {
            Category::factory()->for($user)->create(['name' => $name, 'parent_id' => null]);
        }

        $this->actingAs($user)
            ->get(route("{$this->base_route}.create"))
            ->assertOk()
            ->assertViewHas('parents', fn ($parents) => $parents->values()->all() === ['Apple', 'Mango', 'Zoo']);
    }

    public function test_category_form_preselects_default_aggregation(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->for($user)->create(['default_aggregation' => 'quarter']);

        $checked = fn (string $value) => '/id="default_aggregation_' . $value . '"[^>]*\schecked/';

        $html = $this->actingAs($user)->get(route("{$this->base_route}.create"))->getContent();
        $this->assertMatchesRegularExpression($checked('month'), $html);

        $html = $this->actingAs($user)->get(route("{$this->base_route}.edit", $category))->getContent();
        $this->assertMatchesRegularExpression($checked('quarter'), $html);
        $this->assertDoesNotMatchRegularExpression($checked('month'), $html);
    }

    public function test_category_with_children_cannot_get_a_parent(): void
    {
        $user = User::factory()->create();
        $parent = Category::factory()->for($user)->create(['parent_id' => null]);
        Category::factory()->for($user)->create(['parent_id' => $parent->id]);
        $other = Category::factory()->for($user)->create(['parent_id' => null]);

        $data = ['name' => $parent->name, 'active' => 1, 'default_aggregation' => 'month'];
        $url = route("{$this->base_route}.update", $parent);

        $this->actingAs($user)->patchJson($url, $data + ['parent_id' => $other->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id']);

        // The locked select is not submitted: saving the other fields still works
        $this->actingAs($user)->patchJson($url, $data)->assertRedirect();
        $this->assertNull($parent->fresh()->parent_id);
    }

    public function test_edit_form_excludes_self_and_locks_the_parent_of_a_category_with_children(): void
    {
        $user = User::factory()->create();
        $parent = Category::factory()->for($user)->create(['parent_id' => null]);
        $child = Category::factory()->for($user)->create(['parent_id' => $parent->id]);
        $other = Category::factory()->for($user)->create(['parent_id' => null]);

        $this->actingAs($user)->get(route("{$this->base_route}.edit", $parent))
            ->assertOk()
            ->assertViewHas('parents', fn ($parents) => $parents->keys()->all() === [$other->id])
            ->assertViewHas('parentLocked', true);

        foreach ([$child, $other] as $category) {
            $this->actingAs($user)->get(route("{$this->base_route}.edit", $category))
                ->assertOk()
                ->assertViewHas('parentLocked', false);
        }
    }
}
