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
            'property_id' => ['sometimes', 'integer'],
            'search' => ['sometimes', 'string', 'max:255'],
        ]);

        $reviews = Review::query()
            ->with([
                'reviewer:id,full_name,role',
                'property:id,code,title,slug',
                'booking:id,status',
                'moderator:id,full_name',
            ])
            ->when(
                ! isset($validated['status']),
                fn (Builder $query) => $query->where('status', 'pending'),
            )
            ->when(
                isset($validated['status']) && $validated['status'] !== 'all',
                fn (Builder $query) => $query->where('status', $validated['status']),
            )
            ->when(isset($validated['property_id']), fn (Builder $query) => $query->where('property_id', $validated['property_id']))
            ->when(isset($validated['search']), function (Builder $query) use ($validated): void {
                $term = '%'.$validated['search'].'%';
                $query->where(function (Builder $search) use ($term): void {
                    $search->where('comment', 'like', $term)
                        ->orWhereHas('reviewer', fn (Builder $reviewer) => $reviewer->where('full_name', 'like', $term))
                        ->orWhereHas('property', fn (Builder $property) => $property
                            ->where('title', 'like', $term)
                            ->orWhere('code', 'like', $term));
                });
            })
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return AdminReviewResource::collection($reviews)
            ->additional(['success' => true])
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
                'reviewer:id,full_name,role',
                'property:id,code,title,slug',
                'booking:id,status',
                'moderator:id,full_name',
            ])
            ->findOrFail($review);
    }
}
