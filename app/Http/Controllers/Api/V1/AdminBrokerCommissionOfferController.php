<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BrokerCommissionOffer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class AdminBrokerCommissionOfferController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected', 'all'])],
        ]);

        $offers = BrokerCommissionOffer::query()
            ->with(['broker:id,full_name,email,phone', 'property:id,title,code', 'reviewer:id,full_name'])
            ->when(($validated['status'] ?? 'pending') !== 'all',
                fn (Builder $query) => $query->where('review_status', $validated['status'] ?? 'pending'))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return response()->json(['success' => true, 'data' => $offers]);
    }

    public function approve(Request $request, BrokerCommissionOffer $offer): JsonResponse
    {
        return $this->review($request, $offer, 'approved');
    }

    public function reject(Request $request, BrokerCommissionOffer $offer): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        return $this->review($request, $offer, 'rejected', $validated['reason']);
    }

    private function review(Request $request, BrokerCommissionOffer $offer, string $status, ?string $reason = null): JsonResponse
    {
        DB::transaction(function () use ($request, $offer, $status, $reason): void {
            $locked = BrokerCommissionOffer::query()->lockForUpdate()->findOrFail($offer->id);
            if ($locked->review_status !== 'pending') {
                throw new ConflictHttpException('This broker offer has already been reviewed.');
            }

            $locked->forceFill([
                'review_status' => $status,
                'reviewed_by_admin_id' => $request->user()->id,
                'reviewed_at' => now(),
                'review_notes' => $reason,
            ])->save();
        });

        return response()->json([
            'success' => true,
            'message' => $status === 'approved'
                ? 'Broker commission offer approved for the reviewed case.'
                : 'Broker commission offer rejected.',
            'data' => ['offer' => $offer->fresh()],
        ]);
    }
}
