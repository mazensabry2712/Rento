<?php

namespace App\\Console\\Commands;

use App\\Models\\PropertyPhoto;
use App\\Models\\User;
use App\\Models\\UserDocument;
use Illuminate\\Console\\Command;
use Illuminate\\Support\\Facades\\Storage;

class MigrateImagesToAllPhotos extends Command
{
    protected $signature = 'photos:migrate-to-all-photos {--dry-run : Report images without changing files or database records}';

    protected $description = 'Copy existing uploaded images into the project-root ALL_PHOTOS folder.';

    public function handle(): int
    {
        $dryRun = $this->option('dry-run');
        $counts = [
            'property_photos' => 0,
            'avatars' => 0,
            'verification_images' => 0,
            'missing' => 0,
        ];

        PropertyPhoto::query()
            ->where('disk', '!=', 'all_photos')
            ->orderBy('id')
            ->chunkById(100, function ($photos) use (&$counts, $dryRun): void {
                foreach ($photos as $photo) {
                    if ($this->copyIntoAllPhotos($photo->disk, $photo->storage_path, $dryRun)) {
                        if (! $dryRun) {
                            $photo->forceFill(['disk' => 'all_photos'])->save();
                        }

                        $counts['property_photos']++;
                    } else {
                        $counts['missing']++;
                        $this->warn("Missing property photo #{$photo->id}: {$photo->storage_path}");
                    }
                }
            });

        User::query()
            ->whereNotNull('avatar_path')
            ->orderBy('id')
            ->chunkById(100, function ($users) use (&$counts, $dryRun): void {
                foreach ($users as $user) {
                    if (Storage::disk('all_photos')->exists($user->avatar_path)) {
                        continue;
                    }

                    if ($this->copyIntoAllPhotos('public', $user->avatar_path, $dryRun)) {
                        $counts['avatars']++;
                    } else {
                        $counts['missing']++;
                        $this->warn("Missing avatar for user #{$user->id}: {$user->avatar_path}");
                    }
                }
            });

        UserDocument::query()
            ->where('mime_type', 'like', 'image/%')
            ->where('disk', '!=', 'all_photos')
            ->orderBy('id')
            ->chunkById(100, function ($documents) use (&$counts, $dryRun): void {
                foreach ($documents as $document) {
                    if ($this->copyIntoAllPhotos($document->disk, $document->storage_path, $dryRun)) {
                        if (! $dryRun) {
                            $document->forceFill(['disk' => 'all_photos'])->save();
                        }

                        $counts['verification_images']++;
                    } else {
                        $counts['missing']++;
                        $this->warn("Missing verification image #{$document->id}: {$document->storage_path}");
                    }
                }
            });

        $mode = $dryRun ? 'Dry run' : 'Migration';
        $this->info("{$mode} summary:");
        $this->table(
            ['Image type', 'Count'],
            [
                ['Property photos', $counts['property_photos']],
                ['Profile avatars', $counts['avatars']],
                ['Student verification images', $counts['verification_images']],
                ['Missing source files', $counts['missing']],
            ],
        );

        if ($dryRun) {
            $this->comment('No files or database records were changed.');
        } else {
            $this->comment('Source files were retained; database records now point to ALL_PHOTOS.');
        }

        return self::SUCCESS;
    }

    private function copyIntoAllPhotos(string $sourceDisk, string $path, bool $dryRun): bool
    {
        $destination = Storage::disk('all_photos');

        if ($destination->exists($path)) {
            return true;
        }

        $source = Storage::disk($sourceDisk);

        if (! $source->exists($path)) {
            return false;
        }

        if ($dryRun) {
            return true;
        }

        $stream = $source->readStream($path);

        if (! is_resource($stream)) {
            return false;
        }

        try {
            $destination->writeStream($path, $stream);
        } finally {
            fclose($stream);
        }

        return $destination->exists($path);
    }
}
