<?php

namespace App\Models;

use App\Enums\Theme;
use App\Models\Concerns\SerializesDatesWithOffset;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model as Eloquent;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\DatabaseNotificationCollection;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laragear\TwoFactor\Contracts\TwoFactorAuthenticatable;
use Laragear\TwoFactor\TwoFactorAuthentication;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\ModelFlags\Models\Concerns\HasFlags;
use Spatie\ModelFlags\Models\Flag;
use Spatie\Onboard\Concerns\GetsOnboarded;
use Spatie\Onboard\Concerns\Onboardable;

/**
 * App\Models\User
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $remember_token
 * @property string $language
 * @property string $locale
 * @property Carbon $start_date
 * @property Carbon $end_date
 * @property string $account_details_date_range
 * @property bool $auto_merge_standard_transaction_items
 * @property Carbon|null $recharge_start_date
 * @property list<array{type: string, x: int, w: int}>|null $dashboard_layout
 * @property Theme|null $theme
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, AccountGroup> $accountGroups
 * @property-read int|null $account_groups_count
 * @property-read Collection<int, AccountEntity> $accounts
 * @property-read int|null $accounts_count
 * @property-read Collection<int, Category> $categories
 * @property-read int|null $categories_count
 * @property-read Collection<int, Currency> $currencies
 * @property-read int|null $currencies_count
 * @property-read Collection<int, Flag> $flags
 * @property-read int|null $flags_count
 * @property-read Collection<int, InvestmentGroup> $investmentGroups
 * @property-read int|null $investment_groups_count
 * @property-read Collection<int, Investment> $investments
 * @property-read int|null $investments_count
 * @property-read DatabaseNotificationCollection<int, DatabaseNotification> $notifications
 * @property-read int|null $notifications_count
 * @property-read Collection<int, AccountEntity> $payees
 * @property-read int|null $payees_count
 * @property-read Collection<int, Tag> $tag
 * @property-read int|null $tags_count
 * @property-read Collection<int, PersonalAccessToken> $tokens
 * @property-read int|null $tokens_count
 * @property-read Collection<int, Transaction> $transactions
 * @property-read int|null $transactions_count
 * @method static UserFactory factory($count = null, $state = [])
 * @method static Builder|User flagged(string $name)
 * @method static Builder|User newModelQuery()
 * @method static Builder|User newQuery()
 * @method static Builder|User notFlagged(string $name)
 * @method static Builder|User query()
 * @method static Builder|User whereCreatedAt($value)
 * @method static Builder|User whereEmail($value)
 * @method static Builder|User whereEmailVerifiedAt($value)
 * @method static Builder|User whereEndDate($value)
 * @method static Builder|User whereId($value)
 * @method static Builder|User whereLanguage($value)
 * @method static Builder|User whereLocale($value)
 * @method static Builder|User whereName($value)
 * @method static Builder|User wherePassword($value)
 * @method static Builder|User whereRememberToken($value)
 * @method static Builder|User whereStartDate($value)
 * @method static Builder|User whereUpdatedAt($value)
 * @mixin Eloquent
 * @property-read Collection<int, AiDocument> $aiDocuments
 * @property-read int|null $ai_documents_count
 * @property-read Collection<int, AiProviderConfig> $aiProviderConfigs
 * @property-read int|null $ai_provider_configs_count
 * @property-read AiProviderConfig|null $defaultAiProviderConfig
 * @property-read Collection<int, AiTaskAssignment> $aiTaskAssignments
 * @property-read int|null $ai_task_assignments_count
 * @property-read AiUserSettings|null $aiUserSettings
 * @property-read Collection<int, AiHint> $aiHints
 * @property-read int|null $ai_hints_count
 * @property-read Collection<int, CategoryLearning> $categoryLearning
 * @property-read int|null $category_learning_count
 * @property-read Collection<int, GoogleDriveConfig> $googleDriveConfigs
 * @property-read int|null $google_drive_configs_count
 * @property-read Collection<int, InflationRate> $inflationRates
 * @property-read int|null $inflation_rates_count
 * @property-read Collection<int, InvestmentProviderConfig> $investmentProviderConfigs
 * @property-read int|null $investment_provider_configs_count
 * @property-read Collection<int, ReceivedMail> $receivedMails
 * @property-read int|null $received_mails_count
 * @property-read Collection<int, Tag> $tags
 * @method static Builder<static>|User whereAccountDetailsDateRange($value)
 * @mixin \Eloquent
 */
#[Fillable('name', 'email', 'password', 'language', 'locale', 'start_date', 'end_date', 'account_details_date_range', 'auto_merge_standard_transaction_items', 'recharge_start_date')]
#[Hidden('password', 'remember_token', 'dashboard_layout', 'theme')]
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail, Onboardable, TwoFactorAuthenticatable
{
    use GetsOnboarded;
    use HasApiTokens;
    use HasFactory;
    use HasFlags;
    use Notifiable;
    use SerializesDatesWithOffset;
    use TwoFactorAuthentication;

    /**
     * New users get the modern theme. Users from before themes existed keep null in the database.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'theme' => Theme::ModernSystem->value,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'start_date' => 'datetime',
            'end_date' => 'datetime',
            'auto_merge_standard_transaction_items' => 'boolean',
            'recharge_start_date' => 'date',
            'dashboard_layout' => 'array',
            'theme' => Theme::class,
        ];
    }

    public function accountGroups(): HasMany
    {
        return $this->hasMany(AccountGroup::class);
    }

    /**
     * @return HasMany<AccountEntity, $this>
     */
    public function accounts(): HasMany
    {
        return $this->hasMany(AccountEntity::class)->accounts();
    }

    /**
     * @return HasMany<Category, $this>
     */
    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    public function currencies(): HasMany
    {
        return $this->hasMany(Currency::class);
    }

    public function baseCurrency(): Currency|null
    {
        /** @var Currency|null $baseCurrency */
        $baseCurrency = $this->currencies()
            ->where('base', true)
            ->firstOr(fn () => null);

        return $baseCurrency;
    }

    public function investmentGroups(): HasMany
    {
        return $this->hasMany(InvestmentGroup::class);
    }

    public function investments(): HasMany
    {
        return $this->hasMany(Investment::class);
    }

    /**
     * @return HasMany<AccountEntity, $this>
     */
    public function payees(): HasMany
    {
        return $this->hasMany(AccountEntity::class)->payees();
    }

    /**
     * @return HasMany<Tag, $this>
     */
    public function tags(): HasMany
    {
        return $this->hasMany(Tag::class);
    }

    /**
     * @return HasMany<TransactionTemplate, $this>
     */
    public function transactionTemplates(): HasMany
    {
        return $this->hasMany(TransactionTemplate::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function transactionCount(): int
    {
        return $this->hasMany(Transaction::class)->count();
    }

    public function aiDocuments(): HasMany
    {
        return $this->hasMany(AiDocument::class);
    }

    /**
     * @return HasMany<FileImportProfile, $this>
     */
    public function fileImportProfiles(): HasMany
    {
        return $this->hasMany(FileImportProfile::class)
            ->where('type', 'user');
    }

    /**
     * @return HasMany<AiProviderConfig, $this>
     */
    public function aiProviderConfigs(): HasMany
    {
        return $this->hasMany(AiProviderConfig::class);
    }

    /**
     * @return HasOne<AiProviderConfig, $this>
     */
    public function defaultAiProviderConfig(): HasOne
    {
        return $this->hasOne(AiProviderConfig::class)->where('is_default', true);
    }

    /**
     * @return HasMany<AiTaskAssignment, $this>
     */
    public function aiTaskAssignments(): HasMany
    {
        return $this->hasMany(AiTaskAssignment::class);
    }

    /**
     * @return HasOne<AiUserSettings, $this>
     */
    public function aiUserSettings(): HasOne
    {
        return $this->hasOne(AiUserSettings::class);
    }

    /**
     * @return HasMany<GoogleDriveConfig, $this>
     */
    public function googleDriveConfigs(): HasMany
    {
        return $this->hasMany(GoogleDriveConfig::class);
    }

    /**
     * Whether an enabled Google Drive import leaves the imported files in the monitored folder (no
     * post-import action). Deleting the documents created from them lets a manual full sync import
     * those files again as duplicates.
     */
    public function googleDriveKeepsImportedFiles(): bool
    {
        return $this->googleDriveConfigs()
            ->where('enabled', true)
            ->get()
            ->contains(fn (GoogleDriveConfig $config) => empty($config->post_import_actions));
    }

    /**
     * @return HasMany<AiHint, $this>
     */
    public function aiHints(): HasMany
    {
        return $this->hasMany(AiHint::class);
    }

    /**
     * @return HasMany<InflationRate, $this>
     */
    public function inflationRates(): HasMany
    {
        return $this->hasMany(InflationRate::class);
    }

    /**
     * @return HasMany<CategoryLearning, $this>
     */
    public function categoryLearning(): HasMany
    {
        return $this->hasMany(CategoryLearning::class);
    }

    /**
     * @return HasMany<Budget, $this>
     */
    public function budgets(): HasMany
    {
        return $this->hasMany(Budget::class);
    }

    /**
     * @return HasMany<InvestmentProviderConfig, $this>
     */
    public function investmentProviderConfigs(): HasMany
    {
        return $this->hasMany(InvestmentProviderConfig::class);
    }

    /**
     * Notifications sent with notify() are rendered in the person's language.
     */
    public function preferredLocale(): string
    {
        return $this->language;
    }
}
