<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BrokerCommissionOffer;
use App\Models\Property;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BrokerCommissionOfferController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $offers = BrokerCommissionOffer::query()
            ->where('broker_user_id', $request->user()->id)
            ->with(['property:id,title,code', 'reviewer:id,full_name'])
            ->latest()
            ->paginate(20);

        return response()->json(['success' => true, 'data' => $offers]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'property_id' => ['sometimes', 'nullable', 'integer'],
            'offered_percentage' => ['required', 'numeric', 'between:15,20'],
            'terms' => ['sometimes', 'nullable', 'string', 'max:3000'],
        ]);

        if (isset($validated['property_id'])) {
            Property::query()
                ->where('id', $validated['property_id'])
                ->where('user_id', $request->user()->id)
                ->whereNull('company_id')
                ->firstOrFail();
        }

        $offer = BrokerCommissionOffer::query()->create([
            'broker_user_id' => $request->user()->id,
            'property_id' => $validated['property_id'] ?? null,
            'offered_percentage' => $validated['offered_percentage'],
            'terms' => $validated['terms'] ?? null,
            'review_status' => 'pending',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Broker commission offer submitted and is awaiting Admin review.',
            'data' => ['offer' => $offer],
        ], 201);
    }
}
