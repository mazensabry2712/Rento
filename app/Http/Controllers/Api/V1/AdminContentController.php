<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CmsContent;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminContentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['sometimes', Rule::in(['ad', 'legal_tip'])],
            'search' => ['sometimes', 'string', 'max:180'],
            'status' => ['sometimes', Rule::in(['active', 'inactive', 'published', 'scheduled', 'expired', 'all'])],
            'locale' => ['sometimes', 'string', 'size:2'],
        ]);

        $now = now();
        $search = trim($validated['search'] ?? '');
        $status = $validated['status'] ?? 'all';

        $query = CmsContent::query()
            ->when(isset($validated['type']), fn ($builder) => $builder->where('content_type', $validated['type']))
            ->when(isset($validated['locale']), fn ($builder) => $builder->where('locale', $validated['locale']))
            ->when($search !== '', function ($builder) use ($search): void {
                $builder->where(function ($nested) use ($search): void {
                    $nested->where('title', 'like', '%'.$search.'%')
                        ->orWhere('body', 'like', '%'.$search.'%');

                    if (ctype_digit($search)) {
                        $nested->orWhere('id', (int) $search);
                    }
                });
            })
            ->when($status === 'active', fn ($builder) => $builder->where('is_active', true))
            ->when($status === 'inactive', fn ($builder) => $builder->where('is_active', false))
            ->when($status === 'published', function ($builder) use ($now): void {
                $builder->where('is_active', true)
                    ->where(fn ($schedule) => $schedule->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
                    ->where(fn ($schedule) => $schedule->whereNull('ends_at')->orWhere('ends_at', '>=', $now));
            })
            ->when($status === 'scheduled', function ($builder) use ($now): void {
                $builder->where('is_active', true)->where('starts_at', '>', $now);
            })
            ->when($status === 'expired', function ($builder) use ($now): void {
                $builder->where('is_active', true)->whereNotNull('ends_at')->where('ends_at', '<', $now);
            });

        $items = (clone $query)
            ->orderBy('sort_order')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25);

        $summaryQuery = CmsContent::query()
            ->when(isset($validated['type']), fn ($builder) => $builder->where('content_type', $validated['type']))
            ->when(isset($validated['locale']), fn ($builder) => $builder->where('locale', $validated['locale']));

        $summary = [
            'total' => (clone $summaryQuery)->count(),
            'active' => (clone $summaryQuery)->where('is_active', true)->count(),
            'inactive' => (clone $summaryQuery)->where('is_active', false)->count(),
            'published' => (clone $summaryQuery)->where('is_active', true)
                ->where(fn ($schedule) => $schedule->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
                ->where(fn ($schedule) => $schedule->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
                ->count(),
            'scheduled' => (clone $summaryQuery)->where('is_active', true)->where('starts_at', '>', $now)->count(),
            'expired' => (clone $summaryQuery)->where('is_active', true)->whereNotNull('ends_at')->where('ends_at', '<', $now)->count(),
        ];

        return response()->json([
            'success' => true,
            'data' => $items->items(),
            'summary' => $summary,
            'meta' => [
                'current_page' => $items->currentPage(),
                'last_page' => $items->lastPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
            ],
        ]);
    }

    public function uploadImage(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $path = $validated['image']->storePublicly('cms', 'public');

        return response()->json([
            'success' => true,
            'message' => 'تم رفع الصورة.',
            'data' => [
                'image_url' => Storage::disk('public')->url($path),
            ],
        ], 201);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateContent($request);
        $item = CmsContent::query()->create([
            ...$validated,
            'created_by_admin_id' => $request->user()->id,
            'updated_by_admin_id' => $request->user()->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'تم إنشاء المحتوى.',
            'data' => ['item' => $item],
        ], 201);
    }

    public function update(Request $request, CmsContent $content): JsonResponse
    {
        $validated = $this->validateContent($request, true, $content);
        $content->update([
            ...$validated,
            'updated_by_admin_id' => $request->user()->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'تم تحديث المحتوى.',
            'data' => ['item' => $content->fresh()],
        ]);
    }

    public function destroy(CmsContent $content): JsonResponse
    {
        $content->delete();

        return response()->json(['success' => true, 'message' => 'تم حذف المحتوى.']);
    }

    public function publicIndex(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', Rule::in(['ad', 'legal_tip'])],
            'locale' => ['sometimes', 'string', 'size:2'],
        ]);

        $items = CmsContent::query()
            ->where('content_type', $validated['type'])
            ->where('locale', $validated['locale'] ?? 'ar')
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->orderBy('sort_order')
            ->get(['id', 'content_type', 'title', 'body', 'locale', 'image_url', 'target_url']);

        return response()->json(['success' => true, 'data' => $items]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateContent(Request $request, bool $partial = false, ?CmsContent $content = null): array
    {
        $required = $partial ? 'sometimes' : 'required';

        $validated = $request->validate([
            'content_type' => [$required, Rule::in(['ad', 'legal_tip'])],
            'title' => [$required, 'string', 'max:180'],
            'body' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'locale' => ['sometimes', 'string', 'size:2'],
            'image_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'target_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date'],
        ]);

        $startsAt = array_key_exists('starts_at', $validated) ? $validated['starts_at'] : $content?->starts_at;
        $endsAt = array_key_exists('ends_at', $validated) ? $validated['ends_at'] : $content?->ends_at;

        if ($startsAt !== null && $endsAt !== null && Carbon::parse($endsAt)->lt(Carbon::parse($startsAt))) {
            throw ValidationException::withMessages([
                'ends_at' => 'تاريخ نهاية النشر يجب أن يكون بعد تاريخ البداية أو مساويًا له.',
            ]);
        }

        return $validated;
    }
}
