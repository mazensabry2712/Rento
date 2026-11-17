<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateProfileRequest;
use App\Http\Requests\Api\V1\UploadProfileAvatarRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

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
        $validated = $request->validated();
        $studentFields = Arr::only($validated, ['university', 'college', 'academic_year', 'smoking_status']);
        $userFields = Arr::except($validated, ['university', 'college', 'academic_year']);

        $user->fill($userFields)->save();

        if ($studentFields !== [] && $user->role === UserRole::Student) {
            $user->studentProfile()->updateOrCreate([], $studentFields);
        }

        return response()->json([
            'success' => true,
            'message' => 'Profile updated successfully.',
            'data' => [
                'user' => $this->profileData($user->fresh()),
            ],
        ]);
    }

    public function avatar(User $user): Response
    {
        $path = $user->avatar_path;

        abort_unless(is_string($path) && $path !== '', 404);

        $disk = Storage::disk('all_photos')->exists($path) ? 'all_photos' : 'public';

        abort_unless(Storage::disk($disk)->exists($path), 404);

        return Storage::disk($disk)->response(
            $path,
            null,
            ['Cache-Control' => 'public, max-age=3600'],
        );
    }

    public function updateAvatar(UploadProfileAvatarRequest $request): JsonResponse
    {
        $user = $request->user();
        $oldPath = $user->avatar_path;
        $newPath = $request->file('avatar')->store('avatars/'.$user->id, 'all_photos');

        if (! is_string($newPath)) {
            throw new RuntimeException('The avatar could not be stored.');
        }

        $user->forceFill(['avatar_path' => $newPath])->save();

        if (is_string($oldPath) && $oldPath !== '' && $oldPath !== $newPath) {
            Storage::disk('all_photos')->delete($oldPath);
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
