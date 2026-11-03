<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SaveAmenityRequest;
use App\Http\Resources\Api\V1\AmenityResource;
use App\Models\Amenity;
use Illuminate\Http\JsonResponse;

class AmenityController extends Controller
{
    public function index(): JsonResponse
    {
        return AmenityResource::collection(
            Amenity::query()->where('is_active', true)->orderBy('name_ar')->get(),
        )->additional(['success' => true])->response();
    }

    public function adminIndex(): JsonResponse
    {
        return AmenityResource::collection(
            Amenity::query()->orderBy('name_ar')->paginate(50),
        )->additional(['success' => true])->response();
    }

    public function store(SaveAmenityRequest $request): JsonResponse
    {
        $amenity = Amenity::query()->create($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Amenity created successfully.',
            'data' => [
                'amenity' => new AmenityResource($amenity),
            ],
        ], 201);
    }

    public function update(SaveAmenityRequest $request, Amenity $amenity): JsonResponse
    {
        $amenity->update($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Amenity updated successfully.',
            'data' => [
                'amenity' => new AmenityResource($amenity),
            ],
        ]);
    }

    public function destroy(Amenity $amenity): JsonResponse
    {
        $amenity->delete();

        return response()->json([
            'success' => true,
            'message' => 'Amenity deleted successfully.',
        ]);
    }
}
