<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\AccountEntity;
use App\Models\AccountGroup;
use App\Models\Category;
use App\Models\Currency;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\Support\Str;
use Spatie\Onboard\Facades\Onboard;

#[Middleware('auth:sanctum')]
#[Middleware('verified')]
#[Middleware('abilities:read', only: [
    'getOnboardingData',
])]
#[Middleware('abilities:write', only: [
    'setDismissedFlag', 'setCompletedTourFlag',
])]
class OnboardingApiController extends Controller
{
    /**
     * Get onboarding data
     *
     * Returns onboarding state and steps for a given topic.
     */
    public function getOnboardingData(Request $request, string $topic): JsonResponse
    {
        $this->loadOnboardingSteps($topic);

        return response()->json(
            [
                'dismissed' => $request->user()->hasFlag('dismissOnboardingWidget' . ucfirst($topic)),
                'steps' => $request->user()->onboarding()->steps(),
            ],
            Response::HTTP_OK
        );
    }

    /**
     * Dismiss onboarding widget
     *
     * Marks the onboarding widget as dismissed for a given topic.
     */
    public function setDismissedFlag(Request $request, string $topic): Response
    {
        $this->assertTopicSupported($topic);

        $request->user()->flag('dismissOnboardingWidget' . ucfirst($topic));

        return response()->noContent(Response::HTTP_OK);
    }

    /**
     * Complete onboarding tour
     *
     * Marks the guided tour as completed for a given topic.
     */
    public function setCompletedTourFlag(Request $request, string $topic): Response
    {
        $this->assertTopicSupported($topic);

        $request->user()->flag('viewProductTour-' . Str::studly($topic));

        return response()->noContent(Response::HTTP_OK);
    }

    /**
     * @uses onboardingTopicDataDashboard
     * @uses onboardingTopicDataReportsSchedules
     * @uses onboardingTopicDataAccountGroups
     * @uses onboardingTopicDataInvestmentGroups
     * @uses onboardingTopicDataAiDocuments
     * @uses onboardingTopicDataCategoryLearning
     * @uses onboardingTopicDataAiHints
     * @uses onboardingTopicDataImport
     * @uses onboardingTopicDataInflationRates
     * @uses onboardingTopicDataTransactionStandard
     * @uses onboardingTopicDataTransactionInvestment
     */
    private function loadOnboardingSteps(string $topic): void
    {
        $method = $this->resolveTopicMethod($topic);

        $this->{$method}();
    }

    private function assertTopicSupported(string $topic): void
    {
        $this->resolveTopicMethod($topic);
    }

    private function resolveTopicMethod(string $topic): string
    {
        $normalizedTopic = Str::studly($topic);
        $method = 'onboardingTopicData' . $normalizedTopic;

        abort_unless(method_exists($this, $method), Response::HTTP_NOT_FOUND, __('Onboarding topic not found.'));

        return $method;
    }

    private function onboardingTopicDataDashboard(): void
    {
        Onboard::addStep(__('Have at least one currency added'))
            ->link(route('currencies.create'))
            ->cta(__('Add a currency'))
            ->completeIf(fn (User $model) => Currency::whereUserId($model->id)->count() > 0);

        Onboard::addStep(__('Have your base currency set'))
            ->link(route('currencies.index'))
            ->cta(__('Review currency settings'))
            ->completeIf(fn (User $model) => $model->baseCurrency() !== null);

        Onboard::addStep(__('Have at least one account group added'))
            ->link(route('account-groups.create'))
            ->cta(__('Add an account group'))
            ->completeIf(fn (User $model) => AccountGroup::whereUserId($model->id)->count() > 0);

        Onboard::addStep(__('Have at least one account added'))
            ->link(route('account-entity.create', ['type' => 'account']))
            ->cta(__('Add an account'))
            ->completeIf(fn (User $model) => AccountEntity::whereUserId($model->id)->accounts()->count() > 0);

        Onboard::addStep(__('Have some payees added'))
            ->link(route('account-entity.create', ['type' => 'payee']))
            ->cta(__('Add a payee'))
            ->completeIf(fn (User $model) => AccountEntity::whereUserId($model->id)->payees()->count() > 0);

        Onboard::addStep(__('Have some categories added'))
            ->link(route('categories.create'))
            ->cta(__('Add a category'))
            ->completeIf(fn (User $model) => Category::whereUserId($model->id)->count() > 0);

        Onboard::addStep(__('Add your first transaction'))
            ->link(route('transaction.create', ['type' => 'standard']))
            ->cta(__('Add transaction'))
            ->completeIf(fn (User $model) => $model->transactionCount() > 0);
    }

    private function onboardingTopicDataReportsSchedules(): void
    {
        Onboard::addStep(__('View the guided tour for this page'))
            ->attributes([
                'tour' => true,
                'icon' => 'fa fa-fw fa-info',
            ])
            ->completeIf(fn (User $model) => $model->hasFlag('viewProductTour-ReportsSchedules'));
    }

    private function onboardingTopicDataAccountGroups(): void
    {
        Onboard::addStep(__('View the guided tour for this page'))
            ->attributes([
                'tour' => true,
                'icon' => 'fa fa-fw fa-info',
            ])
            ->completeIf(fn (User $model) => $model->hasFlag('viewProductTour-AccountGroups'));
    }

    private function onboardingTopicDataInvestmentGroups(): void
    {
        Onboard::addStep(__('View the guided tour for this page'))
            ->attributes([
                'tour' => true,
                'icon' => 'fa fa-fw fa-info',
            ])
            ->completeIf(fn (User $model) => $model->hasFlag('viewProductTour-InvestmentGroups'));
    }

    private function onboardingTopicDataInvestments(): void
    {
        Onboard::addStep(__('View the guided tour for this page'))
            ->attributes([
                'tour' => true,
                'icon' => 'fa fa-fw fa-info',
            ])
            ->completeIf(fn (User $model) => $model->hasFlag('viewProductTour-Investments'));
    }

    private function onboardingTopicDataAiDocuments(): void
    {
        Onboard::addStep(__('View the guided tour for this page'))
            ->attributes([
                'tour' => true,
                'icon' => 'fa fa-fw fa-info',
            ])
            ->completeIf(fn (User $model) => $model->hasFlag('viewProductTour-AiDocuments'));
    }

    private function onboardingTopicDataCategoryLearning(): void
    {
        Onboard::addStep(__('View the guided tour for this page'))
            ->attributes([
                'tour' => true,
                'icon' => 'fa fa-fw fa-info',
            ])
            ->completeIf(fn (User $model) => $model->hasFlag('viewProductTour-CategoryLearning'));
    }

    private function onboardingTopicDataAiHints(): void
    {
        Onboard::addStep(__('View the guided tour for this page'))
            ->attributes([
                'tour' => true,
                'icon' => 'fa fa-fw fa-info',
            ])
            ->completeIf(fn (User $model) => $model->hasFlag('viewProductTour-AiHints'));
    }

    private function onboardingTopicDataImport(): void
    {
        Onboard::addStep(__('View the guided tour for this page'))
            ->attributes([
                'tour' => true,
                'icon' => 'fa fa-fw fa-info',
            ])
            ->completeIf(fn (User $model) => $model->hasFlag('viewProductTour-Import'));
    }

    private function onboardingTopicDataInflationRates(): void
    {
        Onboard::addStep(__('View the guided tour for this page'))
            ->attributes([
                'tour' => true,
                'icon' => 'fa fa-fw fa-info',
            ])
            ->completeIf(fn (User $model) => $model->hasFlag('viewProductTour-InflationRates'));
    }

    private function onboardingTopicDataTransactionStandard(): void
    {
        Onboard::addStep(__('View the guided tour for this page'))
            ->attributes([
                'tour' => true,
                'icon' => 'fa fa-fw fa-info',
            ])
            ->completeIf(fn (User $model) => $model->hasFlag('viewProductTour-TransactionStandard'));
    }

    private function onboardingTopicDataTransactionInvestment(): void
    {
        Onboard::addStep(__('View the guided tour for this page'))
            ->attributes([
                'tour' => true,
                'icon' => 'fa fa-fw fa-info',
            ])
            ->completeIf(fn (User $model) => $model->hasFlag('viewProductTour-TransactionInvestment'));
    }
}
