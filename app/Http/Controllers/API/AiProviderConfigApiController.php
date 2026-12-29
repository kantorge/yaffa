<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Middleware\DenyInSandbox;
use App\Http\Requests\AiProviderConfigRequest;
use App\Http\Resources\AiProviderConfigResource;
use App\Models\AiProviderConfig;
use App\Models\User;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Prism\Prism\Facades\Prism;
use Symfony\Component\HttpFoundation\Response;

#[Middleware('auth:sanctum')]
#[Middleware('verified')]
#[Middleware('abilities:settings', only: [
    'index', 'show', 'store', 'update', 'destroy', 'test',
])]
#[Middleware(DenyInSandbox::class, only: ['store', 'update', 'destroy', 'test'])]
class AiProviderConfigApiController extends Controller
{
    /**
     * List the AI providers
     *
     * Returns every AI provider of the authenticated user. API keys are never returned.
     */
    #[Authorize('viewAny', AiProviderConfig::class)]
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(
            AiProviderConfigResource::collection($user->aiProviderConfigs()->with('taskAssignments')->orderBy('id')->get())->resolve(),
            Response::HTTP_OK
        );
    }

    /**
     * Get the default AI provider
     */
    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $config = $user->defaultAiProviderConfig()->first();

        if (! $config) {
            return response()->json([
                'error' => [
                    'code' => 'NOT_FOUND',
                    'message' => __('No AI provider configured yet.'),
                ],
            ], Response::HTTP_NOT_FOUND);
        }

        // As we have just loaded the config for the user, this check is somewhat redundant, but it's good to be consistent and explicit about authorization
        Gate::authorize('view', $config);

        return response()->json((new AiProviderConfigResource($config))->resolve(), Response::HTTP_OK);
    }

    /**
     * Create an AI provider
     *
     * The first provider of the user becomes the default one. The API key is optional for OpenAI-compatible
     * servers only.
     *
     * @throws AuthorizationException
     */
    #[Authorize('create', AiProviderConfig::class)]
    public function store(AiProviderConfigRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $config = DB::transaction(function () use ($user, $request, $validated): AiProviderConfig {
            AiProviderConfig::lockForUser($user->id);

            return $user->aiProviderConfigs()->create([
                'name' => $validated['name'] ?? null,
                'provider' => $validated['provider'],
                'model' => $validated['model'],
                'api_key' => $request->newApiKey(),
                'base_url' => $validated['base_url'] ?? null,
                'vision_enabled' => (bool) ($validated['vision_enabled'] ?? false),
            ]);
        });

        return response()->json((new AiProviderConfigResource($config))->resolve(), Response::HTTP_CREATED);
    }

    /**
     * Update an AI provider
     *
     * A blank `api_key` keeps the stored key, as long as the provider and its base URL don't change. Otherwise
     * a new key is required; for OpenAI-compatible servers the old key is dropped.
     *
     * @throws AuthorizationException
     */
    #[Authorize('update', 'aiProviderConfig')]
    public function update(AiProviderConfigRequest $request, AiProviderConfig $aiProviderConfig): JsonResponse
    {
        $validated = $request->validated();

        $attributes = Arr::only($validated, ['name', 'provider', 'model', 'vision_enabled']);
        $attributes['base_url'] = $validated['base_url'] ?? null;

        if (! $request->usesStoredApiKey() && ! $request->keepsStoredConnection()) {
            $attributes['api_key'] = $request->newApiKey();

            // Blank the known values, so that the dirty check never skips any of these columns: a key must
            // always be written together with what it belongs to, or an overlapping request could pair it with
            // another URL. The old key must not be compared with a new one, as decrypting it fails if it was
            // encrypted with a different APP_KEY.
            $aiProviderConfig->setRawAttributes(
                array_merge($aiProviderConfig->getAttributes(), [
                    'provider' => '',
                    'model' => '',
                    'base_url' => '',
                    'api_key' => $attributes['api_key'] === null ? '' : null,
                ]),
                true
            );
        }

        DB::transaction(function () use ($aiProviderConfig, $attributes, $validated): void {
            // Before the update, in the same order as every other change, or two requests could deadlock
            AiProviderConfig::lockForUser($aiProviderConfig->user_id);
            $aiProviderConfig->update($attributes);

            if (isset($validated['is_default'])) {
                $aiProviderConfig->makeDefault();
            }
        });

        return response()->json((new AiProviderConfigResource($aiProviderConfig))->resolve(), Response::HTTP_OK);
    }

    /**
     * Delete an AI provider
     *
     * Its task assignments are removed. The default provider can only be deleted when it is the last one.
     *
     * @throws AuthorizationException
     */
    #[Authorize('delete', 'aiProviderConfig')]
    public function destroy(AiProviderConfig $aiProviderConfig): JsonResponse
    {
        $deleted = DB::transaction(function () use ($aiProviderConfig): bool {
            AiProviderConfig::lockForUser($aiProviderConfig->user_id);
            $aiProviderConfig->refresh();

            $hasOthers = AiProviderConfig::query()
                ->where('user_id', $aiProviderConfig->user_id)
                ->whereKeyNot($aiProviderConfig->id)
                ->exists();

            return ! ($aiProviderConfig->is_default && $hasOthers) && $aiProviderConfig->delete();
        });

        if (! $deleted) {
            return response()->json([
                'error' => [
                    'code' => 'DEFAULT_PROVIDER_IN_USE',
                    'message' => __('The default provider cannot be deleted while you have other providers. Set another one as default first.'),
                ],
            ], Response::HTTP_CONFLICT);
        }

        return response()->json([], Response::HTTP_NO_CONTENT);
    }

    /**
     * Test the AI provider connection
     *
     * Sends a test prompt to the given AI provider to verify connectivity. With `config_id`, the stored key of
     * that provider is used when no key is given, as long as the provider and its base URL are the same.
     */
    public function test(AiProviderConfigRequest $request): JsonResponse
    {
        // Basic validation is already done by AiProviderConfigRequest
        $validated = $request->validated();

        if ($request->isMissingStoredConfig()) {
            return response()->json([
                'error' => [
                    'code' => 'CONFIG_NOT_FOUND',
                    'message' => __('No existing AI provider configuration found'),
                ],
            ], Response::HTTP_BAD_REQUEST);
        }

        $apiKey = $request->effectiveApiKey();

        try {
            // Try a simple completion to test the connection
            $response = Prism::text()
                ->using($validated['provider'] === 'openai_compatible' ? 'openai' : $validated['provider'], $validated['model'])
                ->usingProviderConfig(AiProviderConfig::buildPrismConfig(
                    $validated['provider'],
                    $apiKey,
                    $validated['base_url'] ?? null,
                ))
                ->withClientOptions(AiProviderConfig::buildPrismClientOptions(
                    $validated['provider'],
                    $validated['base_url'] ?? null,
                ))
                ->withPrompt('Hello, this is a test. Reply with "OK".')
                ->asText();

            AiProviderConfig::assertPrismResponseUsable($response->finishReason);

            if ($response->text) {
                return response()->json([
                    'message' => __('Connection successful'),
                ], Response::HTTP_OK);
            }

            return response()->json([
                'error' => [
                    'code' => 'CONNECTION_FAILED',
                    'message' => __('No response from AI provider'),
                ],
            ], Response::HTTP_BAD_REQUEST);
        } catch (Exception $e) {
            Log::error("AI provider test failed: {$e->getMessage()}");

            return response()->json([
                'error' => [
                    'code' => 'CONNECTION_FAILED',
                    'message' => $e->getMessage(),
                ],
            ], Response::HTTP_BAD_REQUEST);
        }
    }
}
