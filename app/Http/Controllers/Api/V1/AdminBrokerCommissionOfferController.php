<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BrokerCommissionOffer;
use App\Services\NotificationDispatcher;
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
        $reviewedOffer = DB::transaction(function () use ($request, $offer, $status, $reason): BrokerCommissionOffer {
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

            return $locked;
        });

        $broker = $reviewedOffer->broker()->first();
        if ($broker !== null) {
            app(NotificationDispatcher::class)->send(
                $broker,
                $status === 'approved' ? 'broker_commission_offer_approved' : 'broker_commission_offer_rejected',
                $status === 'approved' ? 'تم اعتماد عرض العمولة' : 'تم رفض عرض العمولة',
                $status === 'approved'
                    ? 'تم اعتماد نسبة العمولة المقترحة للحالة المعروضة فقط. لا ينشئ الاعتماد استحقاقًا ماليًا أو عملية دفع.'
                    : 'تم رفض عرض العمولة. السبب: '.($reason ?? 'يرجى مراجعة العرض والتواصل مع الإدارة عند الحاجة.'),
                [
                    'offer_id' => (string) $reviewedOffer->id,
                    'review_status' => $status,
                    'offered_percentage' => (string) $reviewedOffer->offered_percentage,
                    'property_id' => $reviewedOffer->property_id === null
                        ? null
                        : (string) $reviewedOffer->property_id,
                ],
            );
        }

        return response()->json([
            'success' => true,
            'message' => $status === 'approved'
                ? 'Broker commission offer approved for the reviewed case.'
                : 'Broker commission offer rejected.',
            'data' => ['offer' => $reviewedOffer->fresh()],
        ]);
    }
}
