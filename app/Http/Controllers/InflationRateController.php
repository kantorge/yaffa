<?php

namespace App\Http\Controllers;

use App\Models\InflationRate;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class InflationRateController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            'auth',
            'verified',
            new Middleware('can:viewAny,' . InflationRate::class, only: ['index']),
        ];
    }

    public function index(): View
    {
        /**
         * @get("/inflation-rates")
         * @name("inflation-rates.index")
         * @middlewares("web", "auth", "verified")
         */
        return view('inflation-rates.index');
    }
}
