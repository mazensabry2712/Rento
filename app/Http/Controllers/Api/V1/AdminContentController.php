<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CmsContent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class AdminContentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['sometimes', Rule::in(['ad', 'legal_tip'])],
            'search' => ['sometimes', 'string', 'max:180'],
            'status' => ['sometimes', Rule::in(['active', 'inactive', 'all'])],
        ]);

        $items = CmsContent::query()
            ->when(isset($validated['type']), fn ($query) => $query->where('content_type', $validated['type']))
            ->when(isset($validated['search']), fn ($query) => $query->where('title', 'like', '%'.$validated['search'].'%'))
            ->when(($validated['status'] ?? 'all') !== 'all', fn ($query) => $query->where('is_active', $validated['status'] === 'active'))
            ->orderBy('sort_order')
            ->latest()
            ->paginate(25);

        return response()->json([
            'success' => true,
            'data' => $items->items(),
            'meta' => [
                'current_page' => $items->currentPage(),
                'last_page' => $items->lastPage(),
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
        $validated = $this->validateContent($request, true);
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
    private function validateContent(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'content_type' => [$required, Rule::in(['ad', 'legal_tip'])],
            'title' => [$required, 'string', 'max:180'],
            'body' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'locale' => ['sometimes', 'string', 'size:2'],
            'image_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'target_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date', 'after_or_equal:starts_at'],
        ]);
    }
}
