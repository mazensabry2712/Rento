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
                $whatsapp = is_string($digits) && $digits !== ''
                    ? 'https://wa.me/'.$digits
                    : null;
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
