<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\Group;
use App\Models\Neighborhood;
use App\Models\ServiceBody;
use App\Models\ServiceCommittee;
use App\Services\Search\ArabicNormalizer;
use App\Traits\PaginatesApi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class LookupController extends Controller
{
    use PaginatesApi;

    public function search(Request $request, string $entity): JsonResponse
    {
        $rawQuery = trim((string) $request->query('q', ''));
        $normalized = ArabicNormalizer::normalize($rawQuery);
        $perPage = $this->resolvePerPage($request, 20, 100);

        $modelClass = match ($entity) {
            'groups' => Group::class,
            'cities' => City::class,
            'neighborhoods' => Neighborhood::class,
            'committees' => ServiceCommittee::class,
            'servicebodies' => ServiceBody::class,
            default => abort(404),
        };

        // Addresses are searched for groups, but not returned.
        $columns = $entity === 'groups' ? ['ar_name', 'en_name', 'ar_address', 'en_address'] : ['ar_name', 'en_name'];

        // Compared here, not by search_text: that column is empty for records saved
        // before it existed. These lists hold a hundred names or so.
        $matches = $modelClass::query()->orderBy('ar_name')->orderBy('id')->get(['id', ...$columns])
            ->filter(fn (Model $record) => $normalized === ''
                || str_contains(ArabicNormalizer::normalize(implode(' ', array_filter($record->only($columns)))), $normalized))
            ->map(fn (Model $record) => $record->only(['id', 'ar_name', 'en_name']))
            ->values();

        $page = LengthAwarePaginator::resolveCurrentPage();
        $results = new LengthAwarePaginator($matches->forPage($page, $perPage)->values(), $matches->count(), $perPage, $page, ['path' => $request->url()]);

        return response()->json([
            'data' => $results->items(),
            'meta' => [
                'current_page' => $results->currentPage(),
                'last_page' => $results->lastPage(),
                'per_page' => $results->perPage(),
                'total' => $results->total(),
            ],
            'links' => [
                'first' => $results->url(1),
                'last' => $results->url($results->lastPage()),
                'prev' => $results->previousPageUrl(),
                'next' => $results->nextPageUrl(),
            ],
        ]);
    }
}
