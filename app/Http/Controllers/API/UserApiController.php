<?php

namespace App\Http\Controllers\API;

use App\Enums\Theme;
use App\Http\Controllers\Controller;
use App\Http\Requests\DashboardLayoutRequest;
use App\Http\Requests\UserRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

#[Middleware('auth:sanctum')]
#[Middleware('verified')]
#[Middleware('abilities:settings', only: [
    'updateSettings', 'changePassword', 'getPreference', 'setPreference', 'updateDashboardLayout', 'updateTheme',
])]
class UserApiController extends Controller
{
    /**
     * Update user profile settings
     */
    public function updateSettings(UserRequest $request): JsonResponse
    {
        $validated = $request->validated();

        // Variable to hold warning messages
        $warningMessages = [];

        /** @var User $user */
        $user = $request->user();
        $user->fill($validated);

        // If the end_date has changed, we need to recalculate the monthly summaries
        if ($user->isDirty('end_date')) {
            Artisan::call('app:cache:account-monthly-summaries', [
                'userId' => $user->id,
            ]);

            $warningMessages[] = __('Cached monthly summaries need to be recalculated. This may take a while. Please be patient.');
        }

        // Notify the user that the UI language update needs a page refresh
        if ($user->isDirty('language')) {
            $warningMessages[] = __('The language has been updated. Please refresh the page to see the changes.');
        }

        $user->save();

        // Return a JSON response
        return response()->json([
            'warnings' => $warningMessages,
            'data' => [
                'language' => $user->language,
                'locale' => $user->locale,
                'start_date' => $user->start_date,
                'end_date' => $user->end_date,
                'account_details_date_range' => $user->account_details_date_range,
                'auto_merge_standard_transaction_items' => $user->auto_merge_standard_transaction_items,
                'recharge_start_date' => $user->recharge_start_date?->format('Y-m-d'),
            ]
        ]);
    }

    /**
     * Change the authenticated user's password
     */
    public function changePassword(Request $request): JsonResponse
    {
        // This endpoint is not allowed in sandbox mode
        if (config('yaffa.sandbox_mode')) {
            return response()->json([
                'message' => __('This action is not allowed in sandbox mode.'),
            ], 403);
        }

        // This is a very specific endpoint without a dedicated FormRequest, so we need to use a local validator
        $this->validator($request->all())->validate();

        /** @var User $user */
        $user = $request->user();
        $user->password = Hash::make($request['password']);
        $user->save();

        return response()->json();
    }

    protected function validator(array $data): \Illuminate\Contracts\Validation\Validator
    {
        // The rules must be in line with the rules in RegisterController.php
        return Validator::make($data, [
            'current_password' => ['current_password'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);
    }

    /**
     * Get a user preference flag
     */
    public function getPreference(Request $request, string $key): JsonResponse
    {
        $hasFlag = $request->user()->hasFlag($key);

        return response()->json([
            'value' => $hasFlag,
        ]);
    }

    /**
     * Set a user preference flag
     */
    public function setPreference(Request $request, string $key): JsonResponse
    {
        $request->user()->flag($key);

        return response()->json([
            'value' => true,
        ]);
    }

    /**
     * Save the dashboard layout
     *
     * An ordered list of widgets with their column and width. `null` restores the default layout.
     * `restore_onboarding` undoes the dismissal of the onboarding card.
     */
    public function updateDashboardLayout(DashboardLayoutRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        DB::transaction(function () use ($request, $user): void {
            $user->dashboard_layout = $request->layout();
            $user->save();

            // Not derived from the layout: the card may have been dismissed elsewhere since it was loaded
            if ($request->boolean('restore_onboarding')) {
                $user->unflag('dismissOnboardingWidgetDashboard');
            }
        });

        return response()->json([
            'layout' => $user->dashboard_layout,
        ]);
    }

    /**
     * Save the theme, and remember it in this browser for the login page
     */
    public function updateTheme(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'theme' => ['required', 'string', Rule::enum(Theme::class)],
        ]);

        /** @var User $user */
        $user = $request->user();
        $user->theme = Theme::from($validated['theme']);
        $user->save();

        return response()
            ->json(['theme' => $user->theme])
            ->withCookie(Cookie::forever(Theme::COOKIE, $user->theme->value));
    }
}
