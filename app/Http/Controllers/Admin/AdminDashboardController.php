<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Property;
use App\Models\PropertyReport;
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

        return response()->json([
            'success' => true,
            'data' => [
                'stats' => [
                    'users' => User::query()->whereIn('role', ['student', 'tenant', 'owner'])->count(),
                    'pending_users' => User::query()->whereIn('role', ['student', 'tenant', 'owner'])->where('status', 'pending')->count(),
                    'approved_users' => User::query()->whereIn('role', ['student', 'tenant', 'owner'])->where('status', 'approved')->count(),
                    'blocked_users' => User::query()->whereIn('role', ['student', 'tenant', 'owner'])->where('status', 'blocked')->count(),
                    'properties' => Property::query()->count(),
                    'pending_properties' => Property::query()->where('status', 'pending')->whereNotNull('submitted_at')->count(),
                    'approved_properties' => Property::query()->approved()->count(),
                    'rented_properties' => Property::query()->where('status', 'approved')->where('availability_status', 'rented')->count(),
                    'bookings' => Booking::query()->count(),
                    'pending_bookings' => Booking::query()->where('status', 'pending')->count(),
                    'approved_bookings' => Booking::query()->where('status', 'approved')->count(),
                    'pending_documents' => UserDocument::query()->where('document_type', 'student_verification')->where('review_status', 'pending')->count(),
                    'open_reports' => PropertyReport::query()->whereIn('status', ['open', 'under_review'])->count(),
                ],
                'recent_properties' => $recentProperties,
                'recent_bookings' => $recentBookings,
                'generated_at' => now()->toISOString(),
            ],
        ]);
    }
}
