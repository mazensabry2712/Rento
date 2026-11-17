<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class CommissionPolicyController extends Controller
{
    public function show(): JsonResponse
    {
        $policy = config('rento.commission');

        $versionOneBase = (float) ($policy['student']['version_1_base_amount'] ?? 100);
        $versionOneDiscount = (float) ($policy['student']['version_1_discount_amount'] ?? 50);

        return response()->json([
            'success' => true,
            'data' => [
                'active_version' => (int) ($policy['active_version'] ?? 1),
                'version_1' => [
                    'status' => (int) ($policy['active_version'] ?? 1) === 1 ? 'active' : 'historical',
                    'student' => [
                        'base_amount' => $versionOneBase,
                        'discount_amount' => $versionOneDiscount,
                        'payable_amount' => max(0, round($versionOneBase - $versionOneDiscount, 2)),
                        'currency' => 'EGP',
                    ],
                ],
                'version_2' => [
                    'status' => (int) ($policy['active_version'] ?? 1) >= 2 ? 'active' : 'planned_not_activated',
                    'student' => [
                        'percentage' => (float) ($policy['student']['version_2_percentage'] ?? 25),
                        'basis' => ['bed_monthly_rent', 'whole_room_monthly_rent'],
                    ],
                    'owner' => [
                        'percentage' => (float) ($policy['owner_version_2_percentage'] ?? 25),
                        'basis' => 'monthly_rent',
                    ],
                    'broker' => [
                        'minimum_percentage' => (float) ($policy['broker_version_2_min_percentage'] ?? 15),
                        'maximum_percentage' => (float) ($policy['broker_version_2_max_percentage'] ?? 20),
                        'negotiable' => true,
                        'offers_require_admin_review' => true,
                    ],
                    'activation_note' => 'Version 2 rates are not charged until the final payer, calculation base, trigger and refund policies are approved.',
                ],
            ],
        ]);
    }
}
