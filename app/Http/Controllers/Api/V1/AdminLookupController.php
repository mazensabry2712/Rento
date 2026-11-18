<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\LookupOption;
use App\Support\LookupCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminLookupController extends Controller
{
    public function index(LookupCatalog $lookups): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $lookups->all(),
        ]);
    }

    public function store(Request $request, LookupCatalog $lookups): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', Rule::in(['governorate', 'university', 'college', 'religion'])],
            'value' => ['required', 'string', 'min:2', 'max:191'],
            'label' => [Rule::requiredIf(in_array($request->input('type'), ['governorate', 'religion'], true)), 'nullable', 'string', 'min:2', 'max:191'],
            'university' => [
                Rule::requiredIf($request->input('type') === 'college'),
                Rule::prohibitedIf($request->input('type') !== 'college'),
                'nullable',
                'string',
                'min:2',
                'max:191',
            ],
        ]);

        $type = $validated['type'];
        $value = trim($validated['value']);
        $label = trim((string) ($validated['label'] ?? $value));
        $university = trim((string) ($validated['university'] ?? ''));

        if (mb_strlen($value) < 2) {
            throw ValidationException::withMessages([
                'value' => ['القيمة يجب ألا تقل عن حرفين بعد حذف المسافات.'],
            ]);
        }

        if ($label === '') {
            throw ValidationException::withMessages([
                'label' => ['اسم العرض مطلوب.'],
            ]);
        }

        if ($type === 'college' && ! $lookups->universityExists($university)) {
            throw ValidationException::withMessages([
                'university' => ['اختر جامعة موجودة قبل إضافة الكلية.'],
            ]);
        }

        if ($lookups->valueExists($type, $value, $university)) {
            throw ValidationException::withMessages([
                'value' => ['هذه القيمة مسجلة بالفعل.'],
            ]);
        }

        $option = LookupOption::query()->create([
            'type' => $type,
            'value' => $value,
            'label' => in_array($type, ['governorate', 'religion'], true) ? $label : $value,
            'parent_value' => $university,
            'sort_order' => 0,
            'is_active' => true,
            'created_by_admin_id' => $request->user()->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'تمت إضافة عنصر القائمة بنجاح.',
            'data' => [
                'option' => [
                    'id' => $option->id,
                    'type' => $option->type,
                    'value' => $option->value,
                    'label' => $option->label,
                    'university' => $option->type === 'college' ? $option->parent_value : null,
                ],
            ],
        ], 201);
    }
}
