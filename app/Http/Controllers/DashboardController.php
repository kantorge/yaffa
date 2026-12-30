<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\View\View;
use Laracasts\Utilities\JavaScript\JavaScriptFacade;

#[Middleware('auth')]
#[Middleware('verified')]
class DashboardController extends Controller
{
    private const string SEEN_WIDGET_FLAG_PREFIX = 'dashboardWidgetSeen-';

    public function __invoke(Request $request): View
    {
        /**
         * @get("/")
         * @name("home")
         * @middlewares("web", "auth", "verified")
         */
        /** @var User $user */
        $user = $request->user();

        JavaScriptFacade::put([
            'dashboard' => [
                'layout' => $user->dashboard_layout,
                'onboardingDismissed' => $user->hasFlag('dismissOnboardingWidgetDashboard'),
                'hasAiProvider' => $user->aiProviderConfigs()->exists(),
                'hasTagRequiredCategories' => $user->categories()->requiringTag()->exists(),
                'seenWidgets' => $user->flags()
                    ->where('name', 'like', self::SEEN_WIDGET_FLAG_PREFIX . '%')
                    ->pluck('name')
                    ->map(fn (string $name): string => mb_substr($name, mb_strlen(self::SEEN_WIDGET_FLAG_PREFIX)))
                    ->values(),
            ],
        ]);

        return view('pages.dashboard');
    }
}
