<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Enums\UserRole;
use App\Models\CommissionCampaign;
use App\Models\CommissionEntry;
use App\Models\CommissionSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminCommissionController extends Controller
{
    public function index(): JsonResponse
    {
        $settings = $this->settings();
        $campaigns = CommissionCampaign::query()->latest()->paginate(20);
        $summary = [
            'records' => CommissionEntry::query()->count(),
            'gross_amount' => CommissionEntry::query()->sum('gross_amount'),
            'discount_amount' => CommissionEntry::query()->sum('discount_amount'),
            'net_amount' => CommissionEntry::query()->sum('net_amount'),
            'paid_amount' => CommissionEntry::query()->where('status', 'paid')->sum('net_amount'),
            'outstanding_amount' => CommissionEntry::query()->whereIn('status', ['due', 'estimated'])->sum('net_amount'),
        ];

        return response()->json([
            'success' => true,
            'data' => [
                'settings' => $settings,
                'campaigns' => $campaigns,
                'summary' => $summary,
                'ledger_ready' => false,
                'ledger_note' => 'لا يتم إنشاء مستحقات فعلية قبل تسجيل إتمام الإيجار وربط وسيلة التحصيل.',
            ],
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'is_enabled' => ['required', 'boolean'],
            'calculation_type' => ['required', Rule::in(['percentage', 'fixed'])],
            'rate' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'basis' => ['required', Rule::in(['first_month_rent', 'contract_value'])],
            'frequency' => ['required', Rule::in(['one_time', 'monthly'])],
            'payer' => ['required', Rule::in(['owner', 'tenant', 'split'])],
            'currency' => ['required', Rule::in(['EGP'])],
        ]);

        if ($validated['is_enabled'] && (float) $validated['rate'] <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'حدد قيمة عمولة أكبر من صفر قبل تفعيل التحصيل.',
            ], 422);
        }

        if ($validated['calculation_type'] === 'percentage' && (float) $validated['rate'] > 100) {
            return response()->json([
                'success' => false,
                'message' => 'نسبة العمولة لا يمكن أن تتجاوز 100%.',
            ], 422);
        }

        $settings = $this->settings();
        $settings->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'تم حفظ إعدادات العمولة.',
            'data' => ['settings' => $settings->fresh()],
        ]);
    }

    public function storeCampaign(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'discount_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'audience' => ['required', Rule::in(['all', 'student', 'tenant', 'owner'])],
            'is_active' => ['required', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ]);

        $campaign = CommissionCampaign::query()->create([
            ...$validated,
            'created_by_admin_id' => $request->user()->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'تم إنشاء العرض الترويجي.',
            'data' => ['campaign' => $campaign],
        ], 201);
    }

    public function updateCampaign(Request $request, CommissionCampaign $campaign): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'discount_percentage' => ['sometimes', 'required', 'numeric', 'min:0', 'max:100'],
            'audience' => ['sometimes', 'required', Rule::in(['all', 'student', 'tenant', 'owner'])],
            'is_active' => ['sometimes', 'required', 'boolean'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date', 'after_or_equal:starts_at'],
        ]);

        $campaign->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'تم تحديث العرض الترويجي.',
            'data' => ['campaign' => $campaign->fresh()],
        ]);
    }

    public function entries(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(['estimated', 'due', 'paid', 'waived', 'cancelled'])],
        ]);

        $entries = CommissionEntry::query()
            ->with(['property:id,title', 'payer:id,full_name'])
            ->when(isset($validated['status']), fn ($query) => $query->where('status', $validated['status']))
            ->latest()
            ->paginate(25);

        return response()->json([
            'success' => true,
            'data' => $entries->through(fn (CommissionEntry $entry): array => [
                'id' => $entry->id,
                'booking_id' => $entry->booking_id,
                'property_title' => $entry->property?->title,
                'payer_name' => $entry->payer?->full_name,
                'rent_amount' => $entry->rent_amount,
                'gross_amount' => $entry->gross_amount,
                'discount_percentage' => $entry->discount_percentage,
                'discount_amount' => $entry->discount_amount,
                'net_amount' => $entry->net_amount,
                'currency' => $entry->currency,
                'status' => $entry->status,
                'created_at' => $entry->created_at,
                'paid_at' => $entry->paid_at,
            ]),
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'monthly_rent' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'duration_months' => ['required', 'integer', 'min:1', 'max:120'],
            'role' => ['nullable', Rule::in(['student', 'tenant', ...UserRole::propertyManagerValues()])],
        ]);

        $settings = $this->settings();
        $rent = (float) $validated['monthly_rent'];
        $months = (int) $validated['duration_months'];
        $base = $settings->frequency === 'monthly' || $settings->basis === 'first_month_rent'
            ? $rent
            : $rent * $months;
        $units = $settings->frequency === 'monthly' ? $months : 1;
        $gross = ! $settings->is_enabled
            ? 0.0
            : ($settings->calculation_type === 'fixed'
                ? (float) $settings->rate * $units
                : $base * ((float) $settings->rate / 100) * $units);

        $campaignAudiences = ($validated['role'] ?? null) === 'broker'
            ? ['all', 'owner']
            : ['all', $validated['role'] ?? 'all'];

        $campaign = CommissionCampaign::query()
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->whereIn('audience', $campaignAudiences)
            ->orderByDesc('discount_percentage')
            ->first();

        $discountPercentage = $campaign === null ? 0.0 : (float) $campaign->discount_percentage;
        $discount = round($gross * $discountPercentage / 100, 2);
        $net = max(0, round($gross - $discount, 2));

        return response()->json([
            'success' => true,
            'data' => [
                'currency' => $settings->currency,
                'commission_enabled' => $settings->is_enabled,
                'commission_base' => round($base, 2),
                'gross_commission' => round($gross, 2),
                'campaign' => $campaign ? ['id' => $campaign->id, 'name' => $campaign->name] : null,
                'discount_percentage' => $discountPercentage,
                'discount_amount' => $discount,
                'net_commission' => $net,
                'payer' => $settings->payer,
                'frequency' => $settings->frequency,
                'note' => 'حساب توضيحي فقط؛ لا ينشئ مطالبة أو عملية دفع.',
            ],
        ]);
    }

    private function settings(): CommissionSetting
    {
        return CommissionSetting::query()->firstOrCreate(
            ['id' => 1],
            [
                'is_enabled' => false,
                'calculation_type' => 'percentage',
                'rate' => 0,
                'basis' => 'first_month_rent',
                'frequency' => 'one_time',
                'payer' => 'owner',
                'currency' => 'EGP',
            ],
        );
    }
}
