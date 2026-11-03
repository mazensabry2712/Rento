<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class LookupController extends Controller
{
    public function governorates(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => config('sms_ark.lookups.governorates', []),
        ]);
    }

    public function colleges(Request $request): JsonResponse
    {
        $colleges = collect(config('sms_ark.lookups.colleges', []));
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
