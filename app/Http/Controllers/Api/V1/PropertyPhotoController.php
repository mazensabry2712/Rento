<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Property;
use App\Models\PropertyPhoto;
use App\Models\User;
use App\Services\Workspaces\PermissionTeamContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class PropertyPhotoController extends Controller
{
    public function owner(Request $request, int $property, int $photo): Response
    {
        $property = $request->user()->properties()->whereNull('company_id')->findOrFail($property);
        $propertyPhoto = $property->photos()->findOrFail($photo);

        return $this->privatePhotoResponse($propertyPhoto);
    }

    public function company(Request $request, Company $company, int $property, int $photo): Response
    {
        $user = $request->user();
        abort_unless(
            app(PermissionTeamContext::class)->isPlatformSuperAdmin($user)
                || $user->can('company.properties.view'),
            403,
        );

        $companyProperty = Property::query()
            ->where('company_id', $company->id)
            ->findOrFail($property);
        $propertyPhoto = $companyProperty->photos()->findOrFail($photo);

        return $this->privatePhotoResponse($propertyPhoto);
    }

    public function admin(int $property, int $photo): Response
    {
        $property = Property::query()->findOrFail($property);
        $propertyPhoto = $property->photos()->findOrFail($photo);

        return $this->privatePhotoResponse($propertyPhoto);
    }

    public function publicPhoto(Request $request, string $slug, int $photo): Response
    {
        $viewer = $request->user('sanctum');
        $property = Property::query()
            ->visibleTo($viewer instanceof User ? $viewer : null)
            ->when($viewer instanceof User && $viewer->role === UserRole::Student, function ($query) use ($viewer): void {
                $housingType = $viewer->gender === 'male' ? 'boys' : ($viewer->gender === 'female' ? 'girls' : null);
                $query->where(fn ($audience) => $audience
                    ->where('properties.property_type', '!=', 'student')
                    ->orWhere('properties.housing_type', $housingType));
            })
            ->activeCompany()
            ->where('slug', $slug)
            ->where('is_approved', true)
            ->where('status', 'approved')
            ->where('is_hidden', false)
            ->firstOrFail();

        $propertyPhoto = $property->photos()->findOrFail($photo);

        if ($propertyPhoto->room_id !== null) {
            abort_unless(
                $propertyPhoto->room()->where('is_active', true)->exists(),
                404,
            );
        }

        abort_unless(
            Storage::disk($propertyPhoto->disk)->exists($propertyPhoto->storage_path),
            404,
        );

        return Storage::disk($propertyPhoto->disk)->response(
            $propertyPhoto->storage_path,
            null,
            ['Cache-Control' => 'public, max-age=3600'],
        );
    }

    private function privatePhotoResponse(PropertyPhoto $photo): Response
    {
        abort_unless(
            Storage::disk($photo->disk)->exists($photo->storage_path),
            404,
        );

        return Storage::disk($photo->disk)->response(
            $photo->storage_path,
            null,
            ['Cache-Control' => 'private, no-store'],
        );
    }
}
