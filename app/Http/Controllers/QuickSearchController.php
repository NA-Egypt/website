<?php

namespace App\Http\Controllers;

use App\Services\QuickSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QuickSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $query = $request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? '';

        return response()->json(['data' => (new QuickSearch($request->user()))->find($query)])
            ->header('Cache-Control', 'no-store, private');
    }
}
