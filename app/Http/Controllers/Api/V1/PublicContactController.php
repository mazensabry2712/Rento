<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class PublicContactController extends Controller
{
    public function show(): JsonResponse
    {
        $contact = collect(config('rento.contact', []))
            ->map(fn ($value) => is_string($value) ? trim($value) : null)
            ->filter(fn ($value) => filled($value))
            ->all();

        return response()->json([
            'success' => true,
            'data' => ['contact' => $contact],
        ]);
    }
}
