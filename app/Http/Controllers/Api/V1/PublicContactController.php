<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class PublicContactController extends Controller
{
    public function show(): JsonResponse
    {
        $saved = DB::table('public_contact_settings')->where('id', 1)->first();

        $whatsappValue = $saved !== null ? $saved->whatsapp_url : config('rento.contact.whatsapp');

        $whatsapp = null;
        if (is_string($whatsappValue) && trim($whatsappValue) !== '') {
            $whatsappValue = trim($whatsappValue);
            if (str_starts_with($whatsappValue, 'https://')) {
                $whatsapp = $whatsappValue;
            } else {
                $digits = preg_replace('/\\D+/', '', $whatsappValue);
                if (is_string($digits) && $digits !== '') {
                    if (str_starts_with($digits, '00')) {
                        $digits = substr($digits, 2);
                    } elseif (str_starts_with($digits, '0')) {
                        $digits = '20'.substr($digits, 1);
                    } elseif (preg_match('/\\A1[0125][0-9]{8}\\z/', $digits) === 1) {
                        $digits = '20'.$digits;
                    }

                    $whatsapp = 'https://wa.me/'.$digits;
                }
            }
        }

        $contact = [
            'whatsapp' => $whatsapp,
            'tiktok' => $saved !== null ? $saved->tiktok_url : config('rento.contact.tiktok'),
            'facebook' => $saved !== null ? $saved->facebook_url : config('rento.contact.facebook'),
            'instagram' => $saved !== null ? $saved->instagram_url : config('rento.contact.instagram'),
            'email' => $saved !== null ? $saved->email : config('rento.contact.email'),
        ];

        $contact = collect($contact)
            ->map(fn ($value) => is_string($value) ? trim($value) : null)
            ->filter(fn ($value) => filled($value))
            ->all();

        return response()->json([
            'success' => true,
            'data' => ['contact' => $contact],
        ]);
    }
}
