<?php

use App\Http\Controllers\AccountEntityController;
use App\Http\Controllers\AccountGroupController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\AiHintController;
use App\Http\Controllers\CategoryLearningController;
use App\Http\Controllers\CurrencyController;
use App\Http\Controllers\CurrencyRateController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\AiDocumentController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\InflationRateController;
use App\Http\Controllers\InvestmentController;
use App\Http\Controllers\InvestmentGroupController;
use App\Http\Controllers\InvestmentPriceController;
use App\Http\Controllers\RechargeController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\TransactionTemplateController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VerificationController;
use Illuminate\Support\Facades\Route;

/*********************
 * Generic routes
 ********************/
Route::get('/', DashboardController::class)->name('home');
Route::view('/terms', 'pages.sandbox-terms')->name('terms');

/*********************
 * Account and payee related routes
 ********************/
Route::resource('account-groups', AccountGroupController::class)->except(['show', 'destroy']);

Route::resource('account-entity', AccountEntityController::class)
    // Writes are handled only by the API controllers; create and edit redirect to the modal of the list
    ->except(['store', 'update', 'destroy']);

Route::get('/account/history/{account}/{withForecast?}', [AccountEntityController::class, 'history'])
    ->name('account.history');

Route::view('/payees/auto-record-candidates', 'payees.auto-record-candidates')
    ->middleware(['auth', 'verified'])
    ->name('payees.auto-record-candidates');

// Routes to display form to merge two payees
Route::get('/payees/merge/{payeeSource?}', [AccountEntityController::class, 'mergePayeesForm'])
    ->name('payees.merge.form');
Route::post('/payees/merge', [AccountEntityController::class, 'mergePayees'])->name('payees.merge.submit');

/*********************
 * Category related routes
 ********************/
// Routes to display form to merge two categories (before the resource, so 'merge' isn't taken as {category})
Route::get('/categories/merge/{categorySource?}', [CategoryController::class, 'mergeCategoriesForm'])
    ->name('categories.merge.form');
Route::post('/categories/merge', [CategoryController::class, 'mergeCategories'])->name('categories.merge.submit');
Route::resource('categories', CategoryController::class)->except(['destroy']);

// Category learning route
Route::get('/category-learning', [CategoryLearningController::class, 'index'])
    ->name('category-learning.index');

// AI hints route
Route::get('/ai-hints', [AiHintController::class, 'index'])
    ->name('ai-hints.index');

/*********************
 * Currency and currency rate related routes
 ********************/
Route::resource('currencies', CurrencyController::class)->except(['show', 'destroy']);
Route::post('currencies/{currency}/setDefault', [CurrencyController::class, 'setDefault'])
    ->name('currencies.setDefault');

Route::get('/currencyrates/{from}/{to}', [CurrencyRateController::class, 'index'])
    ->name('currency-rate.index');

// Inflation rates route
Route::get('/inflation-rates', [InflationRateController::class, 'index'])
    ->name('inflation-rates.index');

/*********************
 * Investment related routes
 ********************/
Route::resource('investment-groups', InvestmentGroupController::class)->except(['show', 'destroy']);
Route::resource('investments', InvestmentController::class)->except(['destroy']);

Route::get('/investment-price/list/{investment}', [InvestmentPriceController::class, 'list'])
    ->name('investment-price.list');

/*********************
 * Tag related routes
 ********************/
Route::resource('tags', TagController::class)
    ->except(['show', 'destroy']);

/*******************
 * Transaction related routes
 ******************/
Route::get('/transactions/create/{type}', [TransactionController::class, 'create'])
    ->where('type', 'standard|investment')
    ->name('transaction.create');

Route::get('/transactions/{transaction}/{action}', [TransactionController::class, 'openTransaction'])
    ->where('action', 'edit|clone|enter|show|replace|template')
    ->name('transaction.open');

Route::patch('/transactions/{transaction}/skip', [TransactionController::class, 'skipScheduleInstance'])
    ->name('transactions.skipScheduleInstance');
Route::post('/transactions/create-from-draft', [TransactionController::class, 'createFromDraft'])
    ->name('transactions.createFromDraft');

/*******************
 * Transaction template related routes
 ******************/
Route::get('/transaction-templates', [TransactionTemplateController::class, 'index'])
    ->name('transaction-templates.index');
Route::get('/transaction-templates/create/{type}', [TransactionTemplateController::class, 'create'])
    ->where('type', 'standard|investment')
    ->name('transaction-templates.create');
Route::get('/transaction-templates/{template}/edit', [TransactionTemplateController::class, 'edit'])
    ->name('transaction-templates.edit');

/*******************
 * Report related routes
 ******************/
Route::get('/reports/cashflow', [ReportController::class, 'cashFlow'])->name('reports.cashflow');
Route::get('/reports/cash-plan', [ReportController::class, 'cashPlan'])->name('reports.cash-plan');
Route::get('/reports/budgetchart', [ReportController::class, 'budgetChart'])->name('reports.budgetchart');
Route::get('/reports/schedule', [ReportController::class, 'getSchedules'])->name('report.schedules');
Route::get('/reports/transactions', [ReportController::class, 'transactionsByCriteria'])
    ->name('reports.transactions');
Route::get('/reports/timeline', [ReportController::class, 'investmentTimeline'])->name('reports.investment_timeline');
Route::get('/reports/recharges/untagged', [RechargeController::class, 'untagged'])
    ->name('reports.recharges.untagged');
Route::get('/reports/recharges/open', [RechargeController::class, 'openTags'])
    ->name('reports.recharges.open');
Route::post('/reports/recharges/deactivate-settled', [RechargeController::class, 'deactivateSettled'])
    ->name('reports.recharges.deactivate-settled');

/**
 * Miscellanous routes
 */

// Route(s) for search related functionality
Route::get('/search', [SearchController::class, 'search'])->name('search');

// Route for the CSV import functionality
Route::get('/import', [ImportController::class, 'index'])->middleware(['auth', 'verified'])->name('import.index');

// AI document routes
Route::get('/ai-documents', [AiDocumentController::class, 'index'])
    ->name('ai-documents.index');
Route::get('/ai-documents/{aiDocument}', [AiDocumentController::class, 'show'])
    ->name('ai-documents.show');
Route::get('/ai-documents/{aiDocument}/files/{aiDocumentFile}', [AiDocumentController::class, 'file'])
    ->name('ai-documents.files.show');

// User related routes
Route::get('/user/settings', [UserController::class, 'settings'])->name('user.settings');
Route::get('/user/ai-settings', [UserController::class, 'aiSettings'])->name('user.ai-settings');
Route::get('/user/investment-provider-settings', [UserController::class, 'investmentProviderSettings'])
    ->name('user.investment-provider-settings');
Route::get('/user/maintenance', [UserController::class, 'maintenance'])->name('user.maintenance');

/*******************
 * Authentication and verification routes
 *******************/
Auth::routes();
Route::get('/email/verify', [VerificationController::class, 'notice'])
    ->middleware('auth')
    ->name('verification.notice');
Route::get('/email/verify/{id}/{hash}', [VerificationController::class, 'verify'])
    ->middleware(['auth', 'signed'])
    ->name('verification.verify');
Route::post('/email/verification-notification', [VerificationController::class, 'send'])
    ->middleware(['auth', 'throttle:6,1'])
    ->name('verification.send');
