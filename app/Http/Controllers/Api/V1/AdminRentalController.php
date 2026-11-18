<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\RentalResource;
use App\Models\Rental;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminRentalController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(['pending_confirmation', 'confirmed', 'active', 'completed', 'declined', 'cancelled', 'all'])],
            'search' => ['sometimes', 'string', 'max:255'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
        ]);

        $search = trim((string) ($validated['search'] ?? ''));
        $rentals = Rental::query()
            ->with([
                'booking.room',
                'property.owner',
                'tenant',
                'cancellationRequests.requestedBy',
                'cancellationRequests.respondedBy',
                'renewalRequests.requestedBy',
                'renewalRequests.respondedBy',
            ])
            ->when(($validated['status'] ?? 'all') !== 'all',
                fn (Builder $query) => $query->where('status', $validated['status']))
            ->when(isset($validated['from']), fn (Builder $query) => $query->whereDate('starts_on', '>=', $validated['from']))
            ->when(isset($validated['to']), fn (Builder $query) => $query->whereDate('starts_on', '<=', $validated['to']))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $term = '%'.$search.'%';
                $query->where(function (Builder $nested) use ($search, $term): void {
                    if (ctype_digit($search)) {
                        $nested->whereKey((int) $search)->orWhere('booking_id', (int) $search);
                    }

                    $nested->orWhereHas('tenant', fn (Builder $tenant) => $tenant
                        ->where('full_name', 'like', $term)
                        ->orWhere('phone', 'like', $term)
                        ->orWhere('email', 'like', $term))
                        ->orWhereHas('property', fn (Builder $property) => $property
                            ->where('title', 'like', $term)
                            ->orWhere('code', 'like', $term)
                            ->orWhere('city', 'like', $term)
                            ->orWhere('governorate', 'like', $term));
                });
            })
            ->latest()
            ->paginate(30)
            ->withQueryString();

        $summaryRow = Rental::query()->selectRaw(<<<'SQL'
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'pending_confirmation' THEN 1 ELSE 0 END) AS pending_confirmation,
            SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END) AS confirmed,
            SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed,
            SUM(CASE WHEN status = 'declined' THEN 1 ELSE 0 END) AS declined,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled
            SQL)->first();

        $summary = collect(['total', 'pending_confirmation', 'confirmed', 'active', 'completed', 'declined', 'cancelled'])
            ->mapWithKeys(fn (string $key): array => [$key => (int) ($summaryRow?->{$key} ?? 0)])
            ->all();

        return RentalResource::collection($rentals)
            ->additional(['success' => true, 'summary' => $summary])
            ->response();
    }

    public function show(int $rental): JsonResponse
    {
        $record = Rental::query()
            ->with([
                'booking.room',
                'property.owner',
                'tenant',
                'createdBy',
                'handovers.submittedBy',
                'handovers.confirmedBy',
                'handovers.attachments.uploadedBy',
                'cancellationRequests.requestedBy',
                'cancellationRequests.respondedBy',
                'renewalRequests.requestedBy',
                'renewalRequests.respondedBy',
            ])
            ->findOrFail($rental);

        return response()->json([
            'success' => true,
            'data' => ['rental' => new RentalResource($record)],
        ]);
    }
}
