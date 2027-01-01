<?php

use App\Http\Controllers\API\AccountApiController;
use App\Http\Controllers\API\AccountEntityApiController;
use App\Http\Controllers\API\AccountGroupApiController;
use App\Http\Controllers\API\AiDocumentApiController;
use App\Http\Controllers\API\AiProviderConfigApiController;
use App\Http\Controllers\API\AiTaskApiController;
use App\Http\Controllers\API\AiUserSettingsApiController;
use App\Http\Controllers\API\ApiTokenApiController;
use App\Http\Controllers\API\BudgetApiController;
use App\Http\Controllers\API\AiHintApiController;
use App\Http\Controllers\API\CategoryLearningApiController;
use App\Http\Controllers\API\CategoryApiController;
use App\Http\Controllers\API\CurrencyApiController;
use App\Http\Controllers\API\DeviceApiController;
use App\Http\Controllers\API\NotificationApiController;
use App\Http\Controllers\API\CurrencyRateApiController;
use App\Http\Controllers\API\FileImportProfileApiController;
use App\Http\Controllers\API\GoogleDriveConfigApiController;
use App\Http\Controllers\API\ImportApiController;
use App\Http\Controllers\API\InflationRateApiController;
use App\Http\Controllers\API\InvestmentApiController;
use App\Http\Controllers\API\InvestmentGroupApiController;
use App\Http\Controllers\API\InvestmentPriceApiController;
use App\Http\Controllers\API\InvestmentPriceProviderApiController;
use App\Http\Controllers\API\InvestmentProviderConfigApiController;
use App\Http\Controllers\API\MetaApiController;
use App\Http\Controllers\API\OnboardingApiController;
use App\Http\Controllers\API\PayeeApiController;
use App\Http\Controllers\API\PayeeStatsApiController;
use App\Http\Controllers\API\RechargeApiController;
use App\Http\Controllers\API\ReferenceDataApiController;
use App\Http\Controllers\API\ReportApiController;
use App\Http\Controllers\API\SummaryApiController;
use App\Http\Controllers\API\TagApiController;
use App\Http\Controllers\API\TransactionApiController;
use App\Http\Controllers\API\TransactionOriginApiController;
use App\Http\Controllers\API\TransactionTemplateApiController;
use App\Http\Controllers\API\TwoFactorApiController;
use App\Http\Controllers\API\UserApiController;
use Illuminate\Support\Facades\Route;

// ============================================================
// API V1 - Versioned, resource-oriented routes
// ============================================================
Route::prefix('v1')->name('api.v1.')->group(function () {
    // Server info; intentionally public (a token only adds user context)
    Route::get('/meta', [MetaApiController::class, 'show'])->name('meta');

    // Currency endpoints
    Route::delete('/currencies/{currency}', [CurrencyApiController::class, 'destroy'])
        ->name('currencies.destroy');

    // CurrencyRate endpoints
    Route::get('/currency-rates/{from}/{to}', [CurrencyRateApiController::class, 'index'])
        ->name('currency-rates.index');
    Route::post('/currency-rates', [CurrencyRateApiController::class, 'store'])
        ->name('currency-rates.store');
    Route::put('/currency-rates/{currencyRate}', [CurrencyRateApiController::class, 'update'])
        ->name('currency-rates.update');
    Route::delete('/currency-rates/{currencyRate}', [CurrencyRateApiController::class, 'destroy'])
        ->name('currency-rates.destroy');
    Route::post('/currency-rates/{currency}/retrieve-missing', [CurrencyRateApiController::class, 'retrieveMissingCurrencyRateToBase'])
        ->name('currency-rates.retrieve-missing');

    // Inflation rate endpoints
    Route::get('/inflation-rates', [InflationRateApiController::class, 'index'])
        ->name('inflation-rates.index');
    Route::post('/inflation-rates', [InflationRateApiController::class, 'store'])
        ->name('inflation-rates.store');
    Route::patch('/inflation-rates/{inflationRate}', [InflationRateApiController::class, 'update'])
        ->name('inflation-rates.update');
    Route::delete('/inflation-rates/{inflationRate}', [InflationRateApiController::class, 'destroy'])
        ->name('inflation-rates.destroy');

    // InvestmentPrice endpoints
    Route::get('/investment-prices/{investment}', [InvestmentPriceApiController::class, 'index'])
        ->name('investment-prices.index');
    Route::post('/investment-prices', [InvestmentPriceApiController::class, 'store'])
        ->name('investment-prices.store');
    Route::put('/investment-prices/{investmentPrice}', [InvestmentPriceApiController::class, 'update'])
        ->name('investment-prices.update');
    Route::delete('/investment-prices/{investmentPrice}', [InvestmentPriceApiController::class, 'destroy'])
        ->name('investment-prices.destroy');
    Route::post('/investment-prices/{investment}/retrieve-missing', [InvestmentPriceApiController::class, 'retrieveMissingPrices'])
        ->name('investment-prices.retrieve-missing');
    Route::get('/investment-prices/{investment}/check', [InvestmentPriceApiController::class, 'checkPrice'])
        ->name('investment-prices.check');

    // Investment price provider availability
    Route::get('/investment-price-providers/available', [InvestmentPriceProviderApiController::class, 'available'])
        ->name('investment-price-providers.available');
    Route::post('/investment-price-providers/{providerKey}/test-fetch', [InvestmentPriceProviderApiController::class, 'testFetch'])
        ->name('investment-price-providers.test-fetch');

    // InvestmentProviderConfig endpoints
    Route::get('/investment-provider-configs', [InvestmentProviderConfigApiController::class, 'index'])
        ->name('investment-provider-configs.index');
    Route::get('/investment-provider-configs/{providerKey}', [InvestmentProviderConfigApiController::class, 'show'])
        ->name('investment-provider-configs.show');
    Route::patch('/investment-provider-configs/{providerKey}', [InvestmentProviderConfigApiController::class, 'update'])
        ->name('investment-provider-configs.update');
    Route::delete('/investment-provider-configs/{providerKey}', [InvestmentProviderConfigApiController::class, 'destroy'])
        ->name('investment-provider-configs.destroy');
    Route::post('/investment-provider-configs/{providerKey}/test', [InvestmentProviderConfigApiController::class, 'test'])
        ->name('investment-provider-configs.test');

    // AiProviderConfig endpoints
    Route::get('/ai/providers', [AiProviderConfigApiController::class, 'index'])
        ->name('ai.providers.index');
    Route::post('/ai/providers', [AiProviderConfigApiController::class, 'store'])
        ->name('ai.providers.store');
    Route::patch('/ai/providers/{aiProviderConfig}', [AiProviderConfigApiController::class, 'update'])
        ->name('ai.providers.update');
    Route::delete('/ai/providers/{aiProviderConfig}', [AiProviderConfigApiController::class, 'destroy'])
        ->name('ai.providers.destroy');
    Route::post('/ai/providers/test', [AiProviderConfigApiController::class, 'test'])
        ->name('ai.providers.test');

    // Deprecated: the single-provider predecessors of /ai/providers
    Route::get('/ai/config', [AiProviderConfigApiController::class, 'show'])
        ->name('ai.config.show');
    Route::post('/ai/config', [AiProviderConfigApiController::class, 'store'])
        ->name('ai.config.store');
    Route::patch('/ai/config/{aiProviderConfig}', [AiProviderConfigApiController::class, 'update'])
        ->name('ai.config.update');
    Route::delete('/ai/config/{aiProviderConfig}', [AiProviderConfigApiController::class, 'destroy'])
        ->name('ai.config.destroy');
    Route::post('/ai/config/test', [AiProviderConfigApiController::class, 'test'])
        ->name('ai.config.test');

    // AI task assignment endpoints
    Route::get('/ai/tasks', [AiTaskApiController::class, 'index'])
        ->name('ai.tasks.index');
    Route::patch('/ai/tasks', [AiTaskApiController::class, 'update'])
        ->name('ai.tasks.update');

    // AiUserSettings endpoints
    Route::get('/ai/settings', [AiUserSettingsApiController::class, 'show'])
        ->name('ai.settings.show');
    Route::patch('/ai/settings', [AiUserSettingsApiController::class, 'update'])
        ->name('ai.settings.update');

    // GoogleDriveConfig endpoints
    Route::get('/google-drive/config', [GoogleDriveConfigApiController::class, 'show'])
        ->name('google-drive.config.show');
    Route::post('/google-drive/config', [GoogleDriveConfigApiController::class, 'store'])
        ->name('google-drive.config.store');
    Route::patch('/google-drive/config/{googleDriveConfig}', [GoogleDriveConfigApiController::class, 'update'])
        ->name('google-drive.config.update');
    Route::delete('/google-drive/config/{googleDriveConfig}', [GoogleDriveConfigApiController::class, 'destroy'])
        ->name('google-drive.config.destroy');
    Route::post('/google-drive/config/test', [GoogleDriveConfigApiController::class, 'test'])
        ->name('google-drive.config.test');
    Route::post('/google-drive/config/folder-name', [GoogleDriveConfigApiController::class, 'folderNameByCredentials'])
        ->name('google-drive.config.folder-name-by-credentials');
    Route::post('/google-drive/config/folders', [GoogleDriveConfigApiController::class, 'foldersByCredentials'])
        ->name('google-drive.config.folders-by-credentials');
    Route::post('/google-drive/config/{googleDriveConfig}/sync', [GoogleDriveConfigApiController::class, 'sync'])
        ->name('google-drive.config.sync');
    Route::get('/google-drive/config/{googleDriveConfig}/folder-name', [GoogleDriveConfigApiController::class, 'folderName'])
        ->name('google-drive.config.folder-name');
    Route::get('/google-drive/config/{googleDriveConfig}/folders', [GoogleDriveConfigApiController::class, 'folders'])
        ->name('google-drive.config.folders');

    // AI Document endpoints
    Route::post('/documents', [AiDocumentApiController::class, 'store'])
        ->name('documents.store');
    Route::get('/documents/summary', [AiDocumentApiController::class, 'summary'])
        ->name('documents.summary');
    Route::get('/documents', [AiDocumentApiController::class, 'index'])
        ->name('documents.index');
    Route::get('/documents/{aiDocument}', [AiDocumentApiController::class, 'show'])
        ->name('documents.show');
    Route::patch('/documents/{aiDocument}', [AiDocumentApiController::class, 'update'])
        ->name('documents.update');
    Route::post('/documents/reprocess-open', [AiDocumentApiController::class, 'reprocessOpen'])
        ->name('documents.reprocessOpen');
    Route::post('/documents/{aiDocument}/reprocess', [AiDocumentApiController::class, 'reprocess'])
        ->name('documents.reprocess');
    Route::post('/documents/{aiDocument}/dismiss', [AiDocumentApiController::class, 'dismiss'])
        ->name('documents.dismiss');
    Route::post('/documents/{aiDocument}/check-duplicates', [AiDocumentApiController::class, 'checkDuplicates'])
        ->name('documents.checkDuplicates');
    Route::delete('/documents/{aiDocument}', [AiDocumentApiController::class, 'destroy'])
        ->name('documents.destroy');

    // Import endpoints
    Route::post('/imports/parse', [ImportApiController::class, 'parse'])
        ->name('imports.parse');
    Route::get('/imports/file-profiles', [FileImportProfileApiController::class, 'index'])
        ->name('imports.file-profiles.index');
    Route::post('/imports/file-profiles', [FileImportProfileApiController::class, 'store'])
        ->name('imports.file-profiles.store');
    Route::post('/imports/file-profiles/suggest', [FileImportProfileApiController::class, 'suggest'])
        ->name('imports.file-profiles.suggest');
    Route::patch('/imports/file-profiles/{profile}', [FileImportProfileApiController::class, 'update'])
        ->name('imports.file-profiles.update');
    Route::delete('/imports/file-profiles/{profile}', [FileImportProfileApiController::class, 'destroy'])
        ->name('imports.file-profiles.destroy');

    // Account endpoints
    Route::get('/accounts', [AccountApiController::class, 'getList'])
        ->name('accounts.index');
    Route::post('/accounts', [AccountApiController::class, 'storeAccount'])
        ->name('accounts.store');
    Route::get('/accounts/form-options', [AccountApiController::class, 'getFormOptions'])
        ->name('accounts.form-options');
    Route::get('/accounts/investment', [AccountApiController::class, 'getAccountListForInvestments'])
        ->name('accounts.investment');
    Route::get('/accounts/balance', [AccountApiController::class, 'getAccountBalance'])
        ->name('accounts.balance');
    Route::get('/accounts/{accountEntity}/balance', [AccountApiController::class, 'getAccountBalance'])
        ->whereNumber('accountEntity')
        ->name('accounts.balance.show');
    Route::get('/accounts/{accountEntity}/investments', [AccountApiController::class, 'getInvestmentHoldings'])
        ->whereNumber('accountEntity')
        ->name('accounts.investments');
    Route::get('/accounts/{accountEntity}', [AccountApiController::class, 'getItem'])
        ->whereNumber('accountEntity')
        ->name('accounts.show');
    Route::patch('/accounts/{accountEntity}', [AccountApiController::class, 'updateAccount'])
        ->whereNumber('accountEntity')
        ->name('accounts.update');
    Route::post('/accounts/{accountEntity}/monthly-summary', [AccountApiController::class, 'recalculateMonthlySummary'])
        ->whereNumber('accountEntity')
        ->name('accounts.monthly-summary');
    Route::patch('/accounts/{accountEntity}/cash-band', [AccountApiController::class, 'patchCashBand'])
        ->whereNumber('accountEntity')
        ->name('accounts.cash-band');

    // AccountEntity endpoints
    Route::patch('/account-entities/{accountEntity}', [AccountEntityApiController::class, 'patchActive'])
        ->name('account-entities.patch-active');
    Route::delete('/account-entities/{accountEntity}', [AccountEntityApiController::class, 'destroy'])
        ->name('account-entities.destroy');

    // AccountGroup endpoints
    Route::delete('/account-groups/{accountGroup}', [AccountGroupApiController::class, 'destroy'])
        ->name('account-groups.destroy');

    // Budget endpoints
    Route::get('/budgets', [BudgetApiController::class, 'index'])
        ->name('budgets.index');
    Route::post('/budgets', [BudgetApiController::class, 'store'])
        ->name('budgets.store');
    Route::get('/budgets/{budget}', [BudgetApiController::class, 'getItem'])
        ->name('budgets.show');
    Route::patch('/budgets/{budget}', [BudgetApiController::class, 'update'])
        ->name('budgets.update');
    Route::delete('/budgets/{budget}', [BudgetApiController::class, 'destroy'])
        ->name('budgets.destroy');

    // Category endpoints
    Route::get('/categories', [CategoryApiController::class, 'getList'])
        ->name('categories.index');
    Route::post('/categories', [CategoryApiController::class, 'store'])
        ->name('categories.store');
    Route::get('/categories/{category}', [CategoryApiController::class, 'getItem'])
        ->name('categories.show');
    Route::get('/categories/{category}/overview', [CategoryApiController::class, 'overview'])
        ->name('categories.overview');
    Route::patch('/categories/{category}', [CategoryApiController::class, 'patchActive'])
        ->name('categories.patch-active');
    Route::patch('/categories/{category}/budget-suggestions', [CategoryApiController::class, 'patchBudgetSuggestions'])
        ->name('categories.patch-budget-suggestions');
    Route::delete('/categories/{category}', [CategoryApiController::class, 'destroy'])
        ->name('categories.destroy');

    // Category learning endpoints
    Route::get('/category-learning', [CategoryLearningApiController::class, 'index'])
        ->name('category-learning.index');
    Route::post('/category-learning', [CategoryLearningApiController::class, 'store'])
        ->name('category-learning.store');
    Route::post('/category-learning/merge', [CategoryLearningApiController::class, 'merge'])
        ->name('category-learning.merge');
    Route::patch('/category-learning/{categoryLearning}', [CategoryLearningApiController::class, 'update'])
        ->name('category-learning.update');
    Route::post('/category-learning/{categoryLearning}/deactivate', [CategoryLearningApiController::class, 'deactivate'])
        ->name('category-learning.deactivate');
    Route::post('/category-learning/{categoryLearning}/activate', [CategoryLearningApiController::class, 'activate'])
        ->name('category-learning.activate');
    Route::delete('/category-learning/{categoryLearning}', [CategoryLearningApiController::class, 'destroy'])
        ->name('category-learning.destroy');
    Route::get('/category-learning/{categoryLearning}', [CategoryLearningApiController::class, 'show'])
        ->name('category-learning.show');

    // AI hint endpoints
    Route::get('/ai-hints', [AiHintApiController::class, 'index'])
        ->name('ai-hints.index');
    Route::post('/ai-hints', [AiHintApiController::class, 'store'])
        ->name('ai-hints.store');
    Route::get('/ai-hints/{aiHint}', [AiHintApiController::class, 'show'])
        ->name('ai-hints.show');
    Route::patch('/ai-hints/{aiHint}', [AiHintApiController::class, 'update'])
        ->name('ai-hints.update');
    Route::delete('/ai-hints/{aiHint}', [AiHintApiController::class, 'destroy'])
        ->name('ai-hints.destroy');

    // Investment endpoints
    Route::get('/investments', [InvestmentApiController::class, 'index'])
        ->name('investments.index');
    Route::get('/investments/timeline', [InvestmentApiController::class, 'getInvestmentsWithTimeline'])
        ->name('investments.timeline');
    Route::get('/investments/summary', [InvestmentApiController::class, 'summary'])
        ->name('investments.summary');
    Route::get('/investments/{investment}', [InvestmentApiController::class, 'getInvestmentDetails'])
        ->name('investments.show');
    Route::patch('/investments/{investment}', [InvestmentApiController::class, 'patchActive'])
        ->name('investments.patch-active');
    Route::patch('/investments/{investment}/provider-settings', [InvestmentApiController::class, 'updateProviderSettings'])
        ->name('investments.provider-settings.update');
    Route::get('/investments/{investment}/price-history', [InvestmentApiController::class, 'getPriceHistory'])
        ->name('investments.price-history');
    Route::get('/investments/{investment}/display-data', [InvestmentApiController::class, 'getDisplayData'])
        ->name('investments.display-data');
    Route::delete('/investments/{investment}', [InvestmentApiController::class, 'destroy'])
        ->name('investments.destroy');

    // InvestmentGroup endpoints
    Route::delete('/investment-groups/{investmentGroup}', [InvestmentGroupApiController::class, 'destroy'])
        ->name('investment-groups.destroy');

    // Payee endpoints
    Route::get('/payees', [PayeeApiController::class, 'getList'])
        ->name('payees.index');
    Route::post('/payees', [PayeeApiController::class, 'storePayee'])
        ->name('payees.store');
    Route::get('/payees/similar', [PayeeApiController::class, 'getSimilarPayees'])
        ->name('payees.similar');
    Route::get('/payees/category-suggestions/default', [PayeeApiController::class, 'getPayeeDefaultSuggestion'])
        ->name('payees.category-suggestions.default');
    Route::get('/payees/auto-record-candidates', [PayeeApiController::class, 'getAutoRecordCandidates'])
        ->name('payees.auto-record-candidates');
    Route::post('/payees/auto-record-candidates/recalculate', [PayeeApiController::class, 'recalculateAutoRecordCandidates'])
        ->name('payees.auto-record-candidates.recalculate');
    Route::get('/payees/{accountEntity}', [PayeeApiController::class, 'getItem'])
        ->name('payees.show');
    Route::patch('/payees/{accountEntity}', [PayeeApiController::class, 'updatePayee'])
        ->name('payees.update');
    Route::post('/payees/{accountEntity}/category-suggestions/accept/{category}', [PayeeApiController::class, 'acceptPayeeDefaultCategorySuggestion'])
        ->name('payees.category-suggestions.accept');
    Route::post('/payees/{accountEntity}/category-suggestions/dismiss', [PayeeApiController::class, 'dismissPayeeDefaultCategorySuggestion'])
        ->name('payees.category-suggestions.dismiss');
    Route::get('/payees/{accountEntity}/category-stats', [PayeeStatsApiController::class, 'categoryStats'])
        ->name('payees.category-stats');
    Route::get('/payees/{accountEntity}/overview', [PayeeStatsApiController::class, 'overview'])
        ->name('payees.overview');

    // Tag endpoints
    Route::get('/tags', [TagApiController::class, 'getList'])
        ->name('tags.index');
    Route::get('/tags/{tag}', [TagApiController::class, 'getItem'])
        ->name('tags.show');
    Route::patch('/tags/{tag}', [TagApiController::class, 'patchActive'])
        ->name('tags.patch-active');
    Route::delete('/tags/{tag}', [TagApiController::class, 'destroy'])
        ->name('tags.destroy');

    // Transaction template endpoints
    Route::get('/transaction-templates', [TransactionTemplateApiController::class, 'index'])
        ->name('transaction-templates.index');
    Route::post('/transaction-templates', [TransactionTemplateApiController::class, 'store'])
        ->name('transaction-templates.store');
    Route::get('/transaction-templates/{template}', [TransactionTemplateApiController::class, 'show'])
        ->name('transaction-templates.show');
    Route::patch('/transaction-templates/{template}', [TransactionTemplateApiController::class, 'update'])
        ->name('transaction-templates.update');
    Route::delete('/transaction-templates/{template}', [TransactionTemplateApiController::class, 'destroy'])
        ->name('transaction-templates.destroy');

    // Transaction origin endpoints (auto-recorded review)
    Route::get('/transaction-origins', [TransactionOriginApiController::class, 'index'])
        ->name('transaction-origins.index');
    Route::post('/transaction-origins/review', [TransactionOriginApiController::class, 'reviewMany'])
        ->name('transaction-origins.review-many');
    Route::post('/transaction-origins/{origin}/review', [TransactionOriginApiController::class, 'review'])
        ->name('transaction-origins.review');

    // Transaction endpoints
    Route::get('/transactions', [TransactionApiController::class, 'findTransactions'])
        ->name('transactions.index');
    Route::get('/transactions/scheduled-items', [TransactionApiController::class, 'getScheduledItems'])
        ->name('transactions.scheduled-items');
    Route::post('/transactions/duplicate-check', [TransactionApiController::class, 'duplicateCheck'])
        ->name('transactions.duplicate-check');
    Route::post('/transactions/standard', [TransactionApiController::class, 'storeStandard'])
        ->name('transactions.store-standard');
    Route::post('/transactions/investment', [TransactionApiController::class, 'storeInvestment'])
        ->name('transactions.store-investment');
    Route::patch('/transactions/standard/{transaction}', [TransactionApiController::class, 'updateStandard'])
        ->name('transactions.update-standard');
    Route::patch('/transactions/investment/{transaction}', [TransactionApiController::class, 'updateInvestment'])
        ->name('transactions.update-investment');
    Route::patch('/transactions/{transaction}/skip', [TransactionApiController::class, 'skipScheduleInstance'])
        ->name('transactions.skip');
    Route::get('/transactions/{transaction}', [TransactionApiController::class, 'getItem'])
        ->name('transactions.show');
    Route::patch('/transactions/{transaction}/reconciliation', [TransactionApiController::class, 'reconcile'])
        ->name('transactions.reconcile');
    Route::delete('/transactions/{transaction}', [TransactionApiController::class, 'destroy'])
        ->name('transactions.destroy');

    // Report endpoints
    Route::get('/reports/budget-chart', [ReportApiController::class, 'budgetChart'])
        ->name('reports.budget-chart');
    Route::get('/reports/budget-suggestions', [ReportApiController::class, 'budgetSuggestions'])
        ->name('reports.budget-suggestions');
    Route::get('/reports/cashflow', [ReportApiController::class, 'getCashflowData'])
        ->name('reports.cashflow');
    Route::get('/reports/recharges/summary', [RechargeApiController::class, 'summary'])
        ->name('reports.recharges.summary');
    Route::get('/reports/cash-plan', [ReportApiController::class, 'cashPlan'])
        ->name('reports.cash-plan');
    Route::get(
        '/reports/waterfall/{transactionType}/{dataType}/{year}/{month?}',
        [ReportApiController::class, 'getCategoryWaterfallData']
    )
        ->where('transactionType', 'standard|investment|all')
        ->where('dataType', 'budget|result|all')
        ->name('reports.waterfall');

    // Maintenance endpoints
    Route::post('/maintenance/clear-currency-cache', [CurrencyRateApiController::class, 'clearCache'])
        ->name('maintenance.clear-currency-cache');
    Route::post('/maintenance/recalculate-account-monthly-summaries', [AccountEntityApiController::class, 'recalculateAccountMonthlySummaries'])
        ->name('maintenance.recalculate-account-monthly-summaries');
    Route::post('/maintenance/cleanup-ai-document-old-files', [AiDocumentApiController::class, 'cleanupOldFiles'])
        ->name('maintenance.cleanup-ai-document-old-files');

    // Onboarding endpoints
    Route::get('/onboarding/{topic}', [OnboardingApiController::class, 'getOnboardingData'])
        ->name('onboarding.show');
    Route::post('/onboarding/{topic}/dismiss', [OnboardingApiController::class, 'setDismissedFlag'])
        ->name('onboarding.dismiss');
    Route::post('/onboarding/{topic}/complete-tour', [OnboardingApiController::class, 'setCompletedTourFlag'])
        ->name('onboarding.complete-tour');

    // User/settings endpoints
    Route::patch('/users/me/settings', [UserApiController::class, 'updateSettings'])
        ->name('users.me.settings');
    Route::patch('/users/me/password', [UserApiController::class, 'changePassword'])
        ->name('users.me.password');
    Route::get('/users/me/preferences/{key}', [UserApiController::class, 'getPreference'])
        ->where('key', '[A-Za-z0-9_-]{1,100}')
        ->name('users.me.preferences.get');
    Route::put('/users/me/preferences/{key}', [UserApiController::class, 'setPreference'])
        ->where('key', '[A-Za-z0-9_-]{1,100}')
        ->name('users.me.preferences.set');
    Route::put('/users/me/dashboard-layout', [UserApiController::class, 'updateDashboardLayout'])
        ->name('users.me.dashboard-layout');
    Route::put('/users/me/theme', [UserApiController::class, 'updateTheme'])
        ->name('users.me.theme');

    // Combined at-a-glance data for the mobile app
    Route::get('/summary', [SummaryApiController::class, 'show'])
        ->name('summary');

    // Reference data for offline entry (mobile app)
    Route::get('/reference-data', [ReferenceDataApiController::class, 'index'])
        ->name('reference-data');
    Route::get('/reference-data/usage', [ReferenceDataApiController::class, 'usage'])
        ->name('reference-data.usage');

    // Notifications (polling) and push endpoint registration
    Route::get('/notifications', [NotificationApiController::class, 'index'])
        ->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationApiController::class, 'markAllRead'])
        ->name('notifications.read-all');
    Route::post('/notifications/{id}/read', [NotificationApiController::class, 'markRead'])
        ->name('notifications.read');
    Route::post('/devices', [DeviceApiController::class, 'store'])
        ->name('devices.store');
    Route::delete('/devices', [DeviceApiController::class, 'destroy'])
        ->name('devices.destroy');

    // API token endpoints
    Route::get('/users/me/tokens', [ApiTokenApiController::class, 'index'])
        ->name('users.me.tokens.index');
    Route::post('/users/me/tokens', [ApiTokenApiController::class, 'store'])
        ->name('users.me.tokens.store');
    Route::post('/users/me/tokens/pairing', [ApiTokenApiController::class, 'storePairing'])
        ->name('users.me.tokens.pairing');
    Route::post('/users/me/tokens/{id}/pairing', [ApiTokenApiController::class, 'rotatePairing'])
        ->whereNumber('id')
        ->name('users.me.tokens.pairing.rotate');
    Route::delete('/users/me/tokens/{id}', [ApiTokenApiController::class, 'destroy'])
        ->whereNumber('id')
        ->name('users.me.tokens.destroy');

    // Two-factor authentication endpoints
    Route::get('/users/me/two-factor', [TwoFactorApiController::class, 'show'])
        ->name('users.me.two-factor.show');
    Route::post('/users/me/two-factor/enroll', [TwoFactorApiController::class, 'enroll'])
        ->name('users.me.two-factor.enroll');
    Route::post('/users/me/two-factor/confirm', [TwoFactorApiController::class, 'confirm'])
        ->name('users.me.two-factor.confirm');
    Route::post('/users/me/two-factor/disable', [TwoFactorApiController::class, 'disable'])
        ->name('users.me.two-factor.disable');
    Route::post('/users/me/two-factor/recovery-codes', [TwoFactorApiController::class, 'regenerateRecoveryCodes'])
        ->name('users.me.two-factor.recovery-codes');
});
