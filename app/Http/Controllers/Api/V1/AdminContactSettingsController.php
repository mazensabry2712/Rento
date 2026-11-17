<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminContactSettingsController extends Controller
{
    public function show(): JsonResponse
    {
        $settings = DB::table('public_contact_settings')->where('id', 1)->first();

        return response()->json([
            'success' => true,
            'data' => [
                'contact' => [
                    'whatsapp' => $settings?->whatsapp_url,
                    'tiktok' => $settings?->tiktok_url,
                    'facebook' => $settings?->facebook_url,
                    'instagram' => $settings?->instagram_url,
                    'email' => $settings?->email,
                    'updated_at' => $settings?->updated_at,
                    'updated_by_admin_id' => $settings?->updated_by_admin_id,
                ],
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'whatsapp' => ['sometimes', 'nullable', 'url:https', 'max:255'],
            'tiktok' => ['sometimes', 'nullable', 'url:https', 'max:255'],
            'facebook' => ['sometimes', 'nullable', 'url:https', 'max:255'],
            'instagram' => ['sometimes', 'nullable', 'url:https', 'max:255'],
            'email' => ['sometimes', 'nullable', 'email', 'max:191'],
        ]);

        $current = DB::table('public_contact_settings')->where('id', 1)->first();
        $values = [
            'whatsapp_url' => array_key_exists('whatsapp', $validated) ? $validated['whatsapp'] : $current?->whatsapp_url,
            'tiktok_url' => array_key_exists('tiktok', $validated) ? $validated['tiktok'] : $current?->tiktok_url,
            'facebook_url' => array_key_exists('facebook', $validated) ? $validated['facebook'] : $current?->facebook_url,
            'instagram_url' => array_key_exists('instagram', $validated) ? $validated['instagram'] : $current?->instagram_url,
            'email' => array_key_exists('email', $validated)
                ? (filled($validated['email']) ? mb_strtolower($validated['email']) : null)
                : $current?->email,
        ];

        DB::table('public_contact_settings')->updateOrInsert(
            ['id' => 1],
            $values + [
                'updated_by_admin_id' => $request->user()->id,
                'updated_at' => now(),
                'created_at' => $current?->created_at ?? now(),
            ],
        );

        return response()->json([
            'success' => true,
            'message' => 'Public contact settings updated successfully.',
            'data' => [
                'contact' => [
                    'whatsapp' => $values['whatsapp_url'],
                    'tiktok' => $values['tiktok_url'],
                    'facebook' => $values['facebook_url'],
                    'instagram' => $values['instagram_url'],
                    'email' => $values['email'],
                ],
            ],
        ]);
    }
}
