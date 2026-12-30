<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;
use Laracasts\Utilities\JavaScript\JavaScriptFacade;

class ImportController extends Controller
{
    /**
     * Display UI for importing and parsing files.
     */
    public function index(Request $request): View
    {
        /**
         * @get("/import")
         * @name("import.index")
         * @middlewares("web")
         */
        $hasAiProvider = $request->user()
            ->aiProviderConfigs()
            ->exists();

        JavaScriptFacade::put([
            'hasAiProvider' => $hasAiProvider,
        ]);

        return view('import.index');
    }
}
