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
                    'whatsapp' => $this->whatsappLink($settings !== null
                        ? $settings->whatsapp_url
                        : config('rento.contact.whatsapp')),
                    'whatsapp_value' => $settings !== null
                        ? $settings->whatsapp_url
                        : config('rento.contact.whatsapp'),
                    'tiktok' => $settings !== null ? $settings->tiktok_url : config('rento.contact.tiktok'),
                    'facebook' => $settings !== null ? $settings->facebook_url : config('rento.contact.facebook'),
                    'instagram' => $settings !== null ? $settings->instagram_url : config('rento.contact.instagram'),
                    'email' => $settings !== null ? $settings->email : config('rento.contact.email'),
                    'updated_at' => $settings?->updated_at,
                    'updated_by_admin_id' => $settings?->updated_by_admin_id,
                ],
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'whatsapp' => ['sometimes', 'nullable', 'string', 'max:255', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value === null || $value === '') {
                    return;
                }

                $isHttpsUrl = is_string($value)
                    && filter_var($value, FILTER_VALIDATE_URL)
                    && str_starts_with($value, 'https://');
                $isPhone = is_string($value)
                    && preg_match('/\\A(?:\\+20|0020|0)?1[0125][0-9]{8}\\z/', $value) === 1;

                if (! $isHttpsUrl && ! $isPhone) {
                    $fail('WhatsApp must be a secure HTTPS URL or an international phone number.');
                }
            }],
            'tiktok' => ['sometimes', 'nullable', 'url:https', 'max:255'],
            'facebook' => ['sometimes', 'nullable', 'url:https', 'max:255'],
            'instagram' => ['sometimes', 'nullable', 'url:https', 'max:255'],
            'email' => ['sometimes', 'nullable', 'email', 'max:191'],
        ]);

        $current = DB::table('public_contact_settings')->where('id', 1)->first();
        $values = [
            'whatsapp_url' => array_key_exists('whatsapp', $validated)
                ? $validated['whatsapp']
                : ($current === null ? config('rento.contact.whatsapp') : $current->whatsapp_url),
            'tiktok_url' => array_key_exists('tiktok', $validated)
                ? $validated['tiktok']
                : ($current === null ? config('rento.contact.tiktok') : $current->tiktok_url),
            'facebook_url' => array_key_exists('facebook', $validated)
                ? $validated['facebook']
                : ($current === null ? config('rento.contact.facebook') : $current->facebook_url),
            'instagram_url' => array_key_exists('instagram', $validated)
                ? $validated['instagram']
                : ($current === null ? config('rento.contact.instagram') : $current->instagram_url),
            'email' => array_key_exists('email', $validated)
                ? (filled($validated['email']) ? mb_strtolower($validated['email']) : null)
                : ($current === null ? config('rento.contact.email') : $current->email),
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
                    'whatsapp' => $this->whatsappLink($values['whatsapp_url']),
                    'whatsapp_value' => $values['whatsapp_url'],
                    'tiktok' => $values['tiktok_url'],
                    'facebook' => $values['facebook_url'],
                    'instagram' => $values['instagram_url'],
                    'email' => $values['email'],
                ],
            ],
        ]);
    }

    private function whatsappLink(?string $value): ?string
    {
        if (! filled($value)) {
            return null;
        }

        if (str_starts_with($value, 'https://')) {
            return $value;
        }

        $digits = preg_replace('/\\D+/', '', $value);

        if (! is_string($digits) || $digits === '') {
            return null;
        }

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = '20'.substr($digits, 1);
        } elseif (preg_match('/\\A1[0125][0-9]{8}\\z/', $digits) === 1) {
            $digits = '20'.$digits;
        }

        return 'https://wa.me/'.$digits;
    }
}
