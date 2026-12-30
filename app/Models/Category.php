<?php

namespace App\Models;

use App\Enums\CategoryTagRequirement;
use App\Http\Traits\ModelOwnedByUserTrait;
use App\Observers\CategoryObserver;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * App\Models\Category
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string|null $description
 * @property bool $active
 * @property int|null $parent_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read mixed $full_name
 * @property-read Category|null $parent
 * @property-read Collection|AccountEntity[] $payeesNotPreferring
 * @property-read int|null $payees_not_preferring_count
 * @property-read Collection|Transaction[] $transaction
 * @property-read int|null $transaction_count
 * @property-read Collection|TransactionItem[] $transactionItem
 * @property-read int|null $transaction_item_count
 * @property-read User $user
 * @method static Builder|Category active()
 * @method static \Database\Factories\CategoryFactory factory(...$parameters)
 * @method static Builder|Category newModelQuery()
 * @method static Builder|Category newQuery()
 * @method static Builder|Category query()
 * @method static Builder|Category topLevel()
 * @method static Builder|Category whereActive($value)
 * @method static Builder|Category whereCreatedAt($value)
 * @method static Builder|Category whereId($value)
 * @method static Builder|Category whereName($value)
 * @method static Builder|Category whereParentId($value)
 * @method static Builder|Category whereUpdatedAt($value)
 * @method static Builder|Category whereUserId($value)
 * @property string $default_aggregation
 * @property CategoryTagRequirement $tag_requirement
 * @property bool $calculate_budget_suggestions
 * @property-read Collection<int, Category> $children
 * @property-read int|null $children_count
 * @property-read Collection<int, AccountEntity> $payeesDefaulting
 * @property-read int|null $payees_defaulting_count
 * @property-read Collection<int, AccountEntity> $payeesPreferring
 * @property-read int|null $payees_preferring_count
 * @property-read \Illuminate\Database\Eloquent\Relations\Pivot|null $pivot
 * @method static Builder<static>|Category childCategory()
 * @method static Builder<static>|Category parentCategory()
 * @method static Builder<static>|Category requiringTag()
 * @method static Builder<static>|Category whereDefaultAggregation($value)
 * @mixin \Eloquent
 */
#[Fillable('name', 'description', 'active', 'parent_id', 'default_aggregation', 'tag_requirement', 'calculate_budget_suggestions')]
#[Appends('full_name')]
#[ObservedBy([CategoryObserver::class])]
class Category extends Model
{
    use HasFactory;
    use ModelOwnedByUserTrait;

    protected $attributes = [
        'tag_requirement' => 'none',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'tag_requirement' => CategoryTagRequirement::class,
            'calculate_budget_suggestions' => 'boolean',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class);
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function getFullNameAttribute(): string
    {
        $this->loadMissing('parent');
        $parent = $this->relationLoaded('parent') ? $this->getRelation('parent') : null;
        $hasValidParent = $parent && $parent->getKey() !== $this->getKey();

        return ($hasValidParent ? $parent->name . ' > ' : '') . $this->name;
    }

    /**
     * Scope a query to only include active entities.
     */
    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('active', 1);
    }

    /**
     * Scope a query to only include top level categories only.
     */
    #[Scope]
    protected function parentCategory(Builder $query): Builder
    {
        return $query->whereNull('parent_id');
    }

    /**
     * Scope a query to only include child categories only.
     */
    #[Scope]
    protected function childCategory(Builder $query): Builder
    {
        return $query->whereNotNull('parent_id');
    }

    /**
     * Scope a query to only include categories whose items need a tag.
     */
    #[Scope]
    protected function requiringTag(Builder $query): Builder
    {
        return $query->where('tag_requirement', '!=', CategoryTagRequirement::NONE->value);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactionItem(): HasMany
    {
        return $this->hasMany(TransactionItem::class);
    }

    public function budgets(): HasMany
    {
        return $this->hasMany(Budget::class);
    }

    public function transaction(): HasManyThrough
    {
        return $this->hasManyThrough(
            Transaction::class,
            TransactionItem::class,
            'category_id',
            'id',
            'id',
            'transaction_id'
        );
    }

    public function payeesNotPreferring(): BelongsToMany
    {
        return $this->belongsToMany(
            AccountEntity::class,
            'account_entity_category_preference'
        )->where('preferred', false);
    }

    public function payeesPreferring(): BelongsToMany
    {
        return $this->belongsToMany(
            AccountEntity::class,
            'account_entity_category_preference'
        )->where('preferred', true);
    }

    public function payeesDefaulting(): HasManyThrough
    {
        return $this->hasManyThrough(
            AccountEntity::class,
            Payee::class,
            'category_id',
            'config_id',
            'id',
            'id'
        )
            ->where(
                'config_type',
                'payee'
            );
    }
}
