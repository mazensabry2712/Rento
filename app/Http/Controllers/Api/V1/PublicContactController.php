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

        $contact = [
            'whatsapp' => $saved?->whatsapp_url ?? config('rento.contact.whatsapp'),
            'tiktok' => $saved?->tiktok_url ?? config('rento.contact.tiktok'),
            'facebook' => $saved?->facebook_url ?? config('rento.contact.facebook'),
            'instagram' => $saved?->instagram_url ?? config('rento.contact.instagram'),
            'email' => $saved?->email ?? config('rento.contact.email'),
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
