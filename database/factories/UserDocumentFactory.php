<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\UserDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserDocument>
 */
class UserDocumentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'document_type' => 'student_verification',
            'disk' => 'local',
            'storage_path' => 'verification-documents/'.fake()->uuid().'.pdf',
            'original_name' => 'student-document.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1024,
            'review_status' => 'pending',
        ];
    }
}
