<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Booking;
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
        $publicRoles = UserRole::publicRegistrationValues();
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
                    'approved_bookings' => Booking::query()->where('status', 'approved')->count(),
                    'pending_documents' => UserDocument::query()->where('document_type', 'student_verification')->where('review_status', 'pending')->count(),
                    'pending_reviews' => Review::query()->where('status', 'pending')->count(),
                    'open_reports' => PropertyReport::query()->whereIn('status', ['open', 'under_review'])->count(),
                    'property_views' => (int) Property::query()->sum('views_count'),
                    'favorites' => Favorite::query()->count(),
                ],
                'recent_properties' => $recentProperties,
                'recent_bookings' => $recentBookings,
                'charts' => [
                    'user_roles' => $userRoles,
                    'property_types' => $propertyTypes,
                    'booking_statuses' => $bookingStatuses,
                    'booking_months' => $bookingMonths,
                ],
                'generated_at' => now()->toISOString(),
            ],
        ]);
    }
}
