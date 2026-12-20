<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\InflationRateRequest;
use App\Http\Resources\InflationRateResource;
use App\Models\InflationRate;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

#[Middleware('auth:sanctum')]
#[Middleware('verified')]
#[Middleware('abilities:read', only: ['index'])]
#[Middleware('abilities:write', only: ['store', 'update', 'destroy'])]
class InflationRateApiController extends Controller
{
    /**
     * List inflation rates
     *
     * Returns the recorded yearly inflation rates, newest first. A rate is the annual average change
     * in percent compared to the previous year, as a decimal string.
     *
     * @throws AuthorizationException
     */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        Gate::authorize('viewAny', InflationRate::class);

        return response()->json(
            InflationRateResource::collection($user->inflationRates()->orderByDesc('year')->get())->resolve(),
            Response::HTTP_OK
        );
    }

    /**
     * Create an inflation rate
     *
     * Only one rate can be recorded for a year, and the year cannot be in the future.
     *
     * @throws AuthorizationException
     */
    public function store(InflationRateRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        Gate::authorize('create', InflationRate::class);

        $inflationRate = $user->inflationRates()->create($request->validated());

        return response()->json((new InflationRateResource($inflationRate))->resolve(), Response::HTTP_CREATED);
    }

    /**
     * Update an inflation rate
     */
    #[Authorize('update', 'inflationRate')]
    public function update(InflationRateRequest $request, InflationRate $inflationRate): JsonResponse
    {
        $inflationRate->update($request->validated());

        return response()->json((new InflationRateResource($inflationRate))->resolve(), Response::HTTP_OK);
    }

    /**
     * Delete an inflation rate
     */
    #[Authorize('delete', 'inflationRate')]
    public function destroy(InflationRate $inflationRate): JsonResponse
    {
        $inflationRate->delete();

        return response()->json(
            ['inflationRate' => (new InflationRateResource($inflationRate))->resolve()],
            Response::HTTP_OK
        );
    }
}
