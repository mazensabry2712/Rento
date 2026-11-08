<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreReviewRequest;
use App\Http\Resources\Api\V1\ReviewResource;
use App\Models\Booking;
use App\Models\Property;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ReviewController extends Controller
{
    /**
     * Return approved reviews for a published property.
     */
    public function index(Request $request, int $property): JsonResponse
    {
        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $target = Property::query()->approved()->findOrFail($property);
        $approvedReviews = $target->approvedReviews();

        $summary = [
            'average' => round((float) (clone $approvedReviews)->avg('rating'), 1),
            'count' => (int) (clone $approvedReviews)->count(),
        ];

        $reviews = $approvedReviews
            ->with('reviewer:id,full_name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($validated['per_page'] ?? 20)
            ->withQueryString();

        return ReviewResource::collection($reviews)
            ->additional([
                'success' => true,
                'summary' => $summary,
            ])
            ->response();
    }

    /**
     * Let a renter check whether their own approved booking can be reviewed.
     */
    public function bookingReview(Request $request, int $booking): JsonResponse
    {
        $record = Booking::query()
            ->where('tenant_id', $request->user()->id)
            ->with('property')
            ->findOrFail($booking);

        $existing = Review::query()
            ->where('property_id', $record->property_id)
            ->where('user_id', $request->user()->id)
            ->first();

        $alreadyReviewedProperty = $existing !== null;

        $canReview = $record->status === 'approved'
            && $record->property !== null
            && $record->property->status === 'approved'
            && $record->property->is_approved
            && $record->property->user_id !== $request->user()->id
            && ! $alreadyReviewedProperty;

        return response()->json([
            'success' => true,
            'data' => [
                'can_review' => $canReview,
                'review' => $existing ? [
                    'id' => $existing->id,
                    'rating' => $existing->rating,
                    'comment' => $existing->comment,
                    'status' => $existing->status,
                    'rejection_reason' => $existing->rejection_reason,
                    'created_at' => $existing->created_at,
                ] : null,
            ],
        ]);
    }

    /**
     * Submit one review for a property after the owner approved the renter's booking.
     */
    public function store(StoreReviewRequest $request, int $booking): JsonResponse
    {
        $review = DB::transaction(function () use ($request, $booking): Review {
            $record = Booking::query()
                ->where('tenant_id', $request->user()->id)
                ->lockForUpdate()
                ->findOrFail($booking);

            if ($record->status !== 'approved') {
                throw new ConflictHttpException('Only an approved booking can be reviewed.');
            }

            $property = Property::query()->find($record->property_id);

            if (
                $property === null
                || $property->status !== 'approved'
                || ! $property->is_approved
                || $property->user_id === $request->user()->id
            ) {
                throw new ConflictHttpException('This booking is not eligible for a property review.');
            }

            $alreadyReviewed = Review::query()
                ->where('property_id', $property->id)
                ->where('user_id', $request->user()->id)
                ->exists();

            if ($alreadyReviewed) {
                throw new ConflictHttpException('You have already reviewed this property.');
            }

            return Review::query()->create([
                'booking_id' => $record->id,
                'property_id' => $property->id,
                'user_id' => $request->user()->id,
                'rating' => $request->validated('rating'),
                'comment' => $request->validated('comment'),
                'status' => 'pending',
            ]);
        });

        $review->load('reviewer:id,full_name');

        return response()->json([
            'success' => true,
            'message' => 'Review submitted and is awaiting moderation.',
            'data' => [
                'review' => new ReviewResource($review),
            ],
        ], 201);
    }
}
