<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateProfileRequest;
use App\Http\Requests\Api\V1\UploadProfileAvatarRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'user' => $this->profileData($request->user()),
            ],
        ]);
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->fill($request->validated())->save();

        return response()->json([
            'success' => true,
            'message' => 'Profile updated successfully.',
            'data' => [
                'user' => $this->profileData($user->fresh()),
            ],
        ]);
    }

    public function updateAvatar(UploadProfileAvatarRequest $request): JsonResponse
    {
        $user = $request->user();
        $oldPath = $user->avatar_path;
        $newPath = $request->file('avatar')->store('avatars/'.$user->id, 'public');

        if (! is_string($newPath)) {
            throw new RuntimeException('The avatar could not be stored.');
        }

        $user->forceFill(['avatar_path' => $newPath])->save();

        if (is_string($oldPath) && $oldPath !== '') {
            Storage::disk('public')->delete($oldPath);
        }

        return response()->json([
            'success' => true,
            'message' => 'Profile photo updated successfully.',
            'data' => [
                'user' => $this->profileData($user->fresh()),
            ],
        ]);
    }

    /**
     * Build the private profile response. National ID is only exposed here to its owner.
     *
     * @return array<string, mixed>
     */
    private function profileData(User $user): array
    {
        $user->loadMissing('studentProfile');
        $data = (new UserResource($user))->resolve(request());
        $data['national_id'] = $user->national_id;

        return $data;
    }
}
