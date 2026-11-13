<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RejectReviewRequest;
use App\Http\Resources\Api\V1\AdminReviewResource;
use App\Models\Review;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class AdminReviewController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected', 'all'])],
            'property_id' => ['sometimes', 'integer', 'min:1'],
            'rating' => ['sometimes', 'integer', 'between:1,5'],
            'search' => ['sometimes', 'string', 'max:255'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
        ]);

        $searchTerm = trim($validated['search'] ?? '');

        $query = Review::query()
            ->with([
                'reviewer:id,full_name,email,role',
                'property:id,code,title,slug',
                'booking:id,status',
                'moderator:id,full_name',
            ])
            ->when(isset($validated['property_id']), fn (Builder $builder) => $builder->where('property_id', $validated['property_id']))
            ->when(isset($validated['rating']), fn (Builder $builder) => $builder->where('rating', $validated['rating']))
            ->when(isset($validated['from']), fn (Builder $builder) => $builder->whereDate('created_at', '>=', $validated['from']))
            ->when(isset($validated['to']), fn (Builder $builder) => $builder->whereDate('created_at', '<=', $validated['to']))
            ->when($searchTerm !== '', function (Builder $builder) use ($searchTerm): void {
                $builder->where(function (Builder $search) use ($searchTerm): void {
                    $search->where('comment', 'like', '%'.$searchTerm.'%')
                        ->orWhereHas('reviewer', fn (Builder $reviewer) => $reviewer
                            ->where('full_name', 'like', '%'.$searchTerm.'%')
                            ->orWhere('email', 'like', '%'.$searchTerm.'%'))
                        ->orWhereHas('property', fn (Builder $property) => $property
                            ->where('title', 'like', '%'.$searchTerm.'%')
                            ->orWhere('code', 'like', '%'.$searchTerm.'%'));

                    if (ctype_digit($searchTerm)) {
                        $search->orWhere('id', (int) $searchTerm)
                            ->orWhere('booking_id', (int) $searchTerm)
                            ->orWhere('property_id', (int) $searchTerm)
                            ->orWhere('user_id', (int) $searchTerm);
                    }
                });
            });

        $summaryTotal = (clone $query)->count();
        $summary = [
            'total' => $summaryTotal,
            'pending' => (clone $query)->where('status', 'pending')->count(),
            'approved' => (clone $query)->where('status', 'approved')->count(),
            'rejected' => (clone $query)->where('status', 'rejected')->count(),
            'average_rating' => $summaryTotal > 0 ? round((float) (clone $query)->avg('rating'), 1) : null,
        ];

        $status = $validated['status'] ?? 'pending';

        $reviews = (clone $query)
            ->when($status !== 'all', fn (Builder $builder) => $builder->where('status', $status))
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return AdminReviewResource::collection($reviews)
            ->additional([
                'success' => true,
                'summary' => $summary,
            ])
            ->response();
    }

    public function show(int $review): JsonResponse
    {
        $record = $this->findWithRelations($review);

        return response()->json([
            'success' => true,
            'data' => ['review' => new AdminReviewResource($record)],
        ]);
    }

    public function approve(Request $request, int $review): JsonResponse
    {
        $record = DB::transaction(function () use ($request, $review): Review {
            $record = Review::query()->lockForUpdate()->findOrFail($review);

            if ($record->status !== 'pending') {
                abort(Response::HTTP_CONFLICT, 'Only pending reviews can be approved.');
            }

            $record->forceFill([
                'status' => 'approved',
                'reviewed_by_admin_id' => $request->user()->id,
                'reviewed_at' => now(),
                'rejection_reason' => null,
            ])->save();

            return $record;
        });

        return response()->json([
            'success' => true,
            'message' => 'Review approved successfully.',
            'data' => ['review' => new AdminReviewResource($this->findWithRelations($record->id))],
        ]);
    }

    public function reject(RejectReviewRequest $request, int $review): JsonResponse
    {
        $record = DB::transaction(function () use ($request, $review): Review {
            $record = Review::query()->lockForUpdate()->findOrFail($review);

            if ($record->status !== 'pending') {
                abort(Response::HTTP_CONFLICT, 'Only pending reviews can be rejected.');
            }

            $record->forceFill([
                'status' => 'rejected',
                'reviewed_by_admin_id' => $request->user()->id,
                'reviewed_at' => now(),
                'rejection_reason' => $request->validated('reason'),
            ])->save();

            return $record;
        });

        return response()->json([
            'success' => true,
            'message' => 'Review rejected successfully.',
            'data' => ['review' => new AdminReviewResource($this->findWithRelations($record->id))],
        ]);
    }

    private function findWithRelations(int $review): Review
    {
        return Review::query()
            ->with([
                'reviewer:id,full_name,email,role',
                'property:id,code,title,slug',
                'booking:id,status',
                'moderator:id,full_name',
            ])
            ->findOrFail($review);
    }
}
