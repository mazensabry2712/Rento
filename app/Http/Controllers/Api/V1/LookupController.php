<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class LookupController extends Controller
{
    public function governorates(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => config('rento.lookups.governorates', []),
        ]);
    }

    public function cities(Request $request): JsonResponse
    {
        $governorates = array_column(config('rento.lookups.governorates', []), 'value');

        $validated = $request->validate([
            'governorate' => ['required', 'string', Rule::in($governorates)],
        ]);

        return response()->json([
            'success' => true,
            'data' => config('egypt_cities.'.$validated['governorate'], []),
        ]);
    }

    public function colleges(Request $request): JsonResponse
    {
        $colleges = collect(config('rento.lookups.colleges', []));
        $search = Str::lower(trim((string) $request->query('search', '')));
        $university = trim((string) $request->query('university', ''));

        if ($search !== '') {
            $colleges = $colleges->filter(
                fn (array $college): bool => Str::contains(Str::lower($college['label']), $search)
                    || Str::contains(Str::lower($college['university']), $search),
            );
        }

        if ($university !== '') {
            $colleges = $colleges->where('university', $university);
        }

        return response()->json([
            'success' => true,
            'data' => $colleges->values(),
        ]);
    }
}
