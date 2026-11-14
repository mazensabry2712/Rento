<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\CommissionEntry;
use App\Models\Favorite;
use App\Models\Property;
use App\Models\PropertyReport;
use App\Models\Review;
use App\Models\User;
use App\Models\UserDocument;
use Illuminate\Http\JsonResponse;

class AdminDashboardController extends Controller
{
    public function overview(): JsonResponse
    {
        $now = now();
        $publicRoles = UserRole::publicRegistrationValues();

        $dailyActivity = collect(range(6, 0))->map(function (int $daysAgo) use ($now, $publicRoles): array {
            $start = $now->copy()->startOfDay()->subDays($daysAgo);
            $end = $start->copy()->addDay();

            return [
                'key' => $start->toDateString(),
                'label' => $start->locale('ar')->translatedFormat('D d/m'),
                'users' => User::query()->whereIn('role', $publicRoles)
                    ->where('created_at', '>=', $start)->where('created_at', '<', $end)->count(),
                'properties' => Property::query()
                    ->where('created_at', '>=', $start)->where('created_at', '<', $end)->count(),
                'bookings' => Booking::query()
                    ->where('created_at', '>=', $start)->where('created_at', '<', $end)->count(),
            ];
        });

        $commissionRecord = CommissionEntry::query()->selectRaw(<<<'SQL'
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

        $commissionSummary = [
            'records' => (int) ($commissionRecord?->records ?? 0),
            'estimated_records' => (int) ($commissionRecord?->estimated_records ?? 0),
            'due_records' => (int) ($commissionRecord?->due_records ?? 0),
            'paid_records' => (int) ($commissionRecord?->paid_records ?? 0),
            'waived_records' => (int) ($commissionRecord?->waived_records ?? 0),
            'cancelled_records' => (int) ($commissionRecord?->cancelled_records ?? 0),
            'gross_amount' => (float) ($commissionRecord?->gross_amount ?? 0),
            'discount_amount' => (float) ($commissionRecord?->discount_amount ?? 0),
            'net_amount' => (float) ($commissionRecord?->net_amount ?? 0),
            'estimated_amount' => (float) ($commissionRecord?->estimated_amount ?? 0),
            'due_amount' => (float) ($commissionRecord?->due_amount ?? 0),
            'paid_amount' => (float) ($commissionRecord?->paid_amount ?? 0),
            'ledger_ready' => false,
            'ledger_note' => 'السجل للعرض والمتابعة فقط. القيود التقديرية ليست مستحقات واجبة السداد، ولا يمثل المبلغ المسجل كمدفوع دورة تحصيل مكتملة.',
        ];

        $recentProperties = Property::query()
            ->with('owner:id,full_name')
            ->latest()
            ->limit(5)
            ->get(['id', 'user_id', 'code', 'title', 'district', 'monthly_price', 'status', 'created_at'])
            ->map(fn (Property $property): array => [
                'id' => $property->id,
                'code' => $property->code,
                'title' => $property->title,
                'district' => $property->district,
                'monthly_price' => $property->monthly_price,
                'status' => $property->status,
                'owner_name' => $property->owner?->full_name,
                'created_at' => $property->created_at?->toISOString(),
            ]);

        $recentBookings = Booking::query()
            ->with(['tenant:id,full_name', 'property:id,title'])
            ->latest()
            ->limit(5)
            ->get(['id', 'tenant_id', 'property_id', 'status', 'created_at'])
            ->map(fn (Booking $booking): array => [
                'id' => $booking->id,
                'status' => $booking->status,
                'tenant_name' => $booking->tenant?->full_name,
                'property_title' => $booking->property?->title,
                'created_at' => $booking->created_at?->toISOString(),
            ]);

        $roleLabels = [
            'student' => 'طلاب',
            'tenant' => 'مستأجرون',
            'owner' => 'ملاك',
            'broker' => 'سماسرة',
        ];
        $propertyTypeLabels = [
            'student' => 'سكن طلاب',
            'tenant' => 'شقق عادية',
        ];
        $bookingStatusLabels = [
            'pending' => 'قيد الانتظار',
            'approved' => 'مقبول',
            'rejected' => 'مرفوض',
            'cancelled' => 'ملغي',
        ];

        $userRoles = User::query()
            ->whereIn('role', $publicRoles)
            ->selectRaw('role, COUNT(*) as total')
            ->groupBy('role')
            ->get()
            ->map(fn ($row): array => [
                'key' => $row->role->value,
                'label' => $roleLabels[$row->role->value],
                'total' => (int) $row->total,
            ]);

        $propertyTypes = Property::query()
            ->selectRaw('property_type, COUNT(*) as total')
            ->groupBy('property_type')
            ->get()
            ->map(fn ($row): array => [
                'key' => $row->property_type,
                'label' => $propertyTypeLabels[$row->property_type] ?? $row->property_type,
                'total' => (int) $row->total,
            ]);

        $bookingStatuses = Booking::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->get()
            ->map(fn ($row): array => [
                'key' => $row->status,
                'label' => $bookingStatusLabels[$row->status] ?? $row->status,
                'total' => (int) $row->total,
            ]);

        $bookingMonths = collect(range(5, 0))->map(function (int $monthsAgo): array {
            $start = now()->startOfMonth()->subMonths($monthsAgo);
            $end = $start->copy()->addMonth();

            return [
                'key' => $start->format('Y-m'),
                'label' => $start->locale('ar')->translatedFormat('M Y'),
                'total' => Booking::query()
                    ->where('created_at', '>=', $start)
                    ->where('created_at', '<', $end)
                    ->count(),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => [
                'stats' => [
                    'users' => User::query()->whereIn('role', $publicRoles)->count(),
                    'pending_users' => User::query()->whereIn('role', $publicRoles)->where('status', 'pending')->count(),
                    'approved_users' => User::query()->whereIn('role', $publicRoles)->where('status', 'approved')->count(),
                    'blocked_users' => User::query()->whereIn('role', $publicRoles)->where('status', 'blocked')->count(),
                    'properties' => Property::query()->count(),
                    'pending_properties' => Property::query()->where('status', 'pending')->whereNotNull('submitted_at')->count(),
                    'approved_properties' => Property::query()->approved()->count(),
                    'rented_properties' => Property::query()->where('status', 'approved')->where('availability_status', 'rented')->count(),
                    'bookings' => Booking::query()->count(),
                    'pending_bookings' => Booking::query()->where('status', 'pending')->count(),
                    'overdue_bookings_24h' => Booking::query()->where('status', 'pending')
                        ->where('created_at', '<=', $now->copy()->subHours(24))->count(),
                    'overdue_properties_48h' => Property::query()->where('status', 'pending')
                        ->whereNotNull('submitted_at')
                        ->where('submitted_at', '<=', $now->copy()->subHours(48))->count(),
                    'properties_missing_deposit' => Property::query()
                        ->whereIn('status', ['pending', 'approved'])
                        ->whereNull('deposit_amount')->count(),
                    'approved_bookings' => Booking::query()->where('status', 'approved')->count(),
                    'pending_documents' => UserDocument::query()->where('document_type', 'student_verification')->where('review_status', 'pending')->count(),
                    'pending_reviews' => Review::query()->where('status', 'pending')->count(),
                    'open_reports' => PropertyReport::query()->whereIn('status', ['open', 'under_review'])->count(),
                    'property_views' => (int) Property::query()->sum('views_count'),
                    'favorites' => Favorite::query()->count(),
                ],
                'recent_properties' => $recentProperties,
                'recent_bookings' => $recentBookings,
                'commission_summary' => $commissionSummary,
                'charts' => [
                    'user_roles' => $userRoles,
                    'property_types' => $propertyTypes,
                    'booking_statuses' => $bookingStatuses,
                    'booking_months' => $bookingMonths,
                    'daily_activity' => $dailyActivity,
                ],
                'generated_at' => now()->toISOString(),
            ],
        ]);
    }
}
