<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\CommissionCampaign;
use App\Models\CommissionEntry;
use App\Models\CommissionSetting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminCommissionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'campaign_search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'campaign_status' => ['sometimes', Rule::in(['active', 'inactive', 'all'])],
            'campaign_page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $settings = $this->settings();
        $campaignSearch = trim((string) ($validated['campaign_search'] ?? ''));

        $campaigns = CommissionCampaign::query()
            ->when(
                isset($validated['campaign_status']) && $validated['campaign_status'] !== 'all',
                fn (Builder $query) => $query->where('is_active', $validated['campaign_status'] === 'active'),
            )
            ->when($campaignSearch !== '', function (Builder $query) use ($campaignSearch): void {
                $term = '%'.$campaignSearch.'%';

                $query->where(function (Builder $matches) use ($term, $campaignSearch): void {
                    if (ctype_digit($campaignSearch)) {
                        $matches->whereKey((int) $campaignSearch)
                            ->orWhere('name', 'like', $term);
                    } else {
                        $matches->where('name', 'like', $term);
                    }

                    $matches->orWhere('audience', 'like', $term);
                });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20, ['*'], 'campaign_page')
            ->withQueryString();

        $summaryRecord = CommissionEntry::query()->selectRaw(<<<'SQL'
            COUNT(*) AS records,
            SUM(CASE WHEN status = 'estimated' THEN 1 ELSE 0 END) AS estimated_records,
            SUM(CASE WHEN status = 'due' THEN 1 ELSE 0 END) AS due_records,
            SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) AS paid_records,
            SUM(CASE WHEN status = 'waived' THEN 1 ELSE 0 END) AS waived_records,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_records,
            COALESCE(SUM(gross_amount), 0) AS gross_amount,
            COALESCE(SUM(discount_amount), 0) AS discount_amount,
            COALESCE(SUM(net_amount), 0) AS net_amount,
            COALESCE(SUM(CASE WHEN status = 'estimated' THEN net_amount ELSE 0 END), 0) AS estimated_amount,
            COALESCE(SUM(CASE WHEN status = 'due' THEN net_amount ELSE 0 END), 0) AS due_amount,
            COALESCE(SUM(CASE WHEN status = 'paid' THEN net_amount ELSE 0 END), 0) AS paid_amount
            SQL)->first();

        $summary = [
            'records' => (int) ($summaryRecord?->records ?? 0),
            'estimated_records' => (int) ($summaryRecord?->estimated_records ?? 0),
            'due_records' => (int) ($summaryRecord?->due_records ?? 0),
            'paid_records' => (int) ($summaryRecord?->paid_records ?? 0),
            'waived_records' => (int) ($summaryRecord?->waived_records ?? 0),
            'cancelled_records' => (int) ($summaryRecord?->cancelled_records ?? 0),
            'gross_amount' => (float) ($summaryRecord?->gross_amount ?? 0),
            'discount_amount' => (float) ($summaryRecord?->discount_amount ?? 0),
            'net_amount' => (float) ($summaryRecord?->net_amount ?? 0),
            'estimated_amount' => (float) ($summaryRecord?->estimated_amount ?? 0),
            'due_amount' => (float) ($summaryRecord?->due_amount ?? 0),
            'paid_amount' => (float) ($summaryRecord?->paid_amount ?? 0),
            // Estimates are informational; only entries explicitly marked due count as outstanding.
            'outstanding_amount' => (float) ($summaryRecord?->due_amount ?? 0),
        ];

        return response()->json([
            'success' => true,
            'data' => [
                'settings' => $settings,
                'campaigns' => $campaigns,
                'summary' => $summary,
                'ledger_ready' => false,
                'ledger_note' => 'السجل للعرض فقط. لا يتم إنشاء مستحقات أو تسجيل تحصيل قبل اعتماد حدث إتمام الإيجار وربط وسيلة التحصيل. القيود التقديرية ليست مستحقات واجبة السداد.',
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
            'ends_at' => ['sometimes', 'nullable', 'date'],
        ]);

        $effectiveStart = array_key_exists('starts_at', $validated)
            ? $validated['starts_at']
            : $campaign->starts_at;
        $effectiveEnd = array_key_exists('ends_at', $validated)
            ? $validated['ends_at']
            : $campaign->ends_at;

        if ($effectiveStart !== null && $effectiveEnd !== null
            && Carbon::parse($effectiveEnd)->lt(Carbon::parse($effectiveStart))) {
            throw ValidationException::withMessages([
                'ends_at' => 'تاريخ نهاية العرض يجب أن يكون بعد تاريخ بدايته أو مساويًا له.',
            ]);
        }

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
            'status' => ['sometimes', Rule::in(['estimated', 'due', 'paid', 'waived', 'cancelled', 'all'])],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date', 'after_or_equal:from'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $searchTerm = trim((string) ($validated['search'] ?? ''));

        $entries = CommissionEntry::query()
            ->with([
                'property:id,code,title',
                'payer:id,full_name,phone,email',
            ])
            ->when(
                isset($validated['status']) && $validated['status'] !== 'all',
                fn (Builder $query) => $query->where('status', $validated['status']),
            )
            ->when(isset($validated['from']), fn (Builder $query) => $query->whereDate('created_at', '>=', $validated['from']))
            ->when(isset($validated['to']), fn (Builder $query) => $query->whereDate('created_at', '<=', $validated['to']))
            ->when($searchTerm !== '', function (Builder $query) use ($searchTerm): void {
                $term = '%'.$searchTerm.'%';

                $query->where(function (Builder $matches) use ($term, $searchTerm): void {
                    if (ctype_digit($searchTerm)) {
                        $id = (int) $searchTerm;
                        $matches->whereKey($id)
                            ->orWhere('booking_id', $id)
                            ->orWhere('property_id', $id);
                    } else {
                        $matches->whereHas('property', fn (Builder $property) => $property
                            ->where('title', 'like', $term)
                            ->orWhere('code', 'like', $term));
                    }

                    $matches
                        ->orWhereHas('payer', fn (Builder $payer) => $payer
                            ->where('full_name', 'like', $term)
                            ->orWhere('phone', 'like', $term)
                            ->orWhere('email', 'like', $term));
                });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return response()->json([
            'success' => true,
            'data' => $entries->through(fn (CommissionEntry $entry): array => [
                'id' => $entry->id,
                'booking_id' => $entry->booking_id,
                'property_id' => $entry->property_id,
                'property_code' => $entry->property?->code,
                'property_title' => $entry->property?->title,
                'payer_user_id' => $entry->payer_user_id,
                'payer_name' => $entry->payer?->full_name,
                'payer_phone' => $entry->payer?->phone,
                'rent_amount' => $entry->rent_amount,
                'commission_base' => $entry->commission_base,
                'commission_rate' => $entry->commission_rate,
                'gross_amount' => $entry->gross_amount,
                'discount_percentage' => $entry->discount_percentage,
                'discount_amount' => $entry->discount_amount,
                'net_amount' => $entry->net_amount,
                'currency' => $entry->currency,
                'status' => $entry->status,
                'accrued_at' => $entry->accrued_at,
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
            ->orderByDesc('id')
            ->first();

        $discountPercentage = $campaign === null ? 0.0 : (float) $campaign->discount_percentage;
        $discount = round($gross * $discountPercentage / 100, 2);
        $net = max(0, round($gross - $discount, 2));

        return response()->json([
            'success' => true,
            'data' => [
                'currency' => $settings->currency,
                'commission_enabled' => $settings->is_enabled,
                'calculation_type' => $settings->calculation_type,
                'rate' => (float) $settings->rate,
                'commission_base' => round($base, 2),
                'calculation_units' => $units,
                'gross_commission' => round($gross, 2),
                'campaign' => $campaign ? ['id' => $campaign->id, 'name' => $campaign->name] : null,
                'discount_percentage' => $discountPercentage,
                'discount_amount' => $discount,
                'net_commission' => $net,
                'payer' => $settings->payer,
                'frequency' => $settings->frequency,
                'note' => 'حساب توضيحي فقط؛ لا ينشئ مطالبة أو عملية دفع.',
                'campaign_note' => 'يطبق أعلى خصم متاح فقط ولا يتم جمع خصومات العروض.',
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
