<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ViewingAppointmentResource;
use App\Models\ViewingAppointment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminViewingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(['pending', 'confirmed', 'rejected', 'cancelled', 'completed'])],
            'property_id' => ['sometimes', 'integer'],
            'requester_id' => ['sometimes', 'integer'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
            'search' => ['sometimes', 'string', 'max:120'],
        ]);

        $appointments = ViewingAppointment::query()
            ->when(isset($validated['status']), fn (Builder $query) => $query->where('status', $validated['status']))
            ->when(isset($validated['property_id']), fn (Builder $query) => $query->where('property_id', $validated['property_id']))
            ->when(isset($validated['requester_id']), fn (Builder $query) => $query->where('requester_id', $validated['requester_id']))
            ->when(isset($validated['from']), fn (Builder $query) => $query->whereHas('slot', fn (Builder $slot) => $slot->where('starts_at', '>=', $validated['from'])))
            ->when(isset($validated['to']), fn (Builder $query) => $query->whereHas('slot', fn (Builder $slot) => $slot->where('starts_at', '<=', $validated['to'])))
            ->when(isset($validated['search']), fn (Builder $query) => $query->where(function (Builder $nested) use ($validated): void {
                $nested->whereHas('property', fn (Builder $property) => $property
                    ->where('title', 'like', '%'.$validated['search'].'%')
                    ->orWhere('code', 'like', '%'.$validated['search'].'%'))
                    ->orWhereHas('requester', fn (Builder $requester) => $requester
                        ->where('full_name', 'like', '%'.$validated['search'].'%')
                        ->orWhere('phone', 'like', '%'.$validated['search'].'%'));
            }))
            ->with(['property', 'slot', 'requester', 'rescheduleRequests.requestedSlot'])
            ->latest()
            ->paginate(30)
            ->withQueryString();

        return ViewingAppointmentResource::collection($appointments)
            ->additional(['success' => true])
            ->response();
    }
}
