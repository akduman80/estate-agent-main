<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\MobileDraftImport;
use App\Models\Project;
use App\Models\ProjectImage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ListingLifecycleDeletionService
{
    public function deleteExpired(int $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $listing = Listing::whereKey($id)->lockForUpdate()->first();
            if (! $listing || app(ListingLifecycleService::class)->isExempt($listing)
                || $listing->publication_status !== 'expired' || ! $listing->expired_at
                || $listing->expired_at->copy()->addDays(config('listings.renewal_grace_days'))->gt(now())) {
                return false;
            }
            $files = [];
            foreach ($listing->images()->pluck('image_path')->merge($listing->mobile_video_paths ?? [])->push($listing->video_path)->filter()->unique() as $path) {
                $files[] = ['disk' => 'public', 'path' => $path];
            }
            $imports = MobileDraftImport::where('listing_id', $listing->id)->whereNull('project_id')->lockForUpdate()->get();
            foreach ($imports as $import) {
                foreach ($import->media ?? [] as $file) {
                    $files[] = $file;
                }
            }
            DB::table('listing_lifecycle_deletions')->insert([
                'listing_id' => $listing->id, 'owner_id' => $listing->user_id, 'title' => $listing->title,
                'published_at' => $listing->published_at, 'expires_at' => $listing->expires_at,
                'expired_at' => $listing->expired_at, 'deleted_at' => now(),
                'pending_files' => json_encode(array_values(array_unique($files, SORT_REGULAR)), JSON_THROW_ON_ERROR),
            ]);
            // Existing Eloquent delete path, observers and FK behavior are retained.
            $listing->delete();
            foreach ($imports as $import) {
                $import->delete();
            }

            return true;
        });
    }

    public function cleanFiles(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $audit = DB::table('listing_lifecycle_deletions')->where('listing_id', $id)->lockForUpdate()->first();
            if (! $audit || $audit->files_cleaned_at) {
                return;
            }
            $pending = [];
            foreach (json_decode($audit->pending_files, true, flags: JSON_THROW_ON_ERROR) as $file) {
                try {
                    $path = $file['path'] ?? '';
                    $disk = $file['disk'] ?? '';
                    if (! $this->isUpload($disk, $path)) {
                        // Default/seed files and unrelated storage paths are never removed.
                        continue;
                    }
                    if ($this->isReferenced($path)) {
                        continue;
                    }
                    $storage = Storage::disk($disk);
                    if ($storage->exists($path) && ! $storage->delete($path)) {
                        throw new RuntimeException('Dosya silinemedi.');
                    }
                } catch (\Throwable $error) {
                    $pending[] = $file;
                    Log::error('listing_lifecycle_file_cleanup_failed', ['listing_id' => $id, 'path' => $file['path'] ?? null, 'error' => $error->getMessage()]);
                }
            }
            DB::table('listing_lifecycle_deletions')->where('listing_id', $id)->update([
                'pending_files' => json_encode($pending, JSON_THROW_ON_ERROR),
                'files_cleaned_at' => $pending ? null : now(),
            ]);
        });
    }

    private function isUpload(string $disk, string $path): bool
    {
        if (str_contains($path, '..') || str_contains($path, '\\') || str_starts_with($path, '/')) {
            return false;
        }

        return ($disk === 'public' && (str_starts_with($path, 'listings/') || str_starts_with($path, 'mobile-drafts/')))
            || ($disk === 'local' && str_starts_with($path, 'mobile-drafts/'));
    }

    private function isReferenced(string $path): bool
    {
        return ListingImage::where('image_path', $path)->exists()
            || ProjectImage::where('image_path', $path)->exists()
            || Listing::where('video_path', $path)->orWhereJsonContains('mobile_video_paths', $path)->exists()
            || Project::where('video_path', $path)->orWhere('cover_image', $path)->orWhereJsonContains('mobile_video_paths', $path)->exists()
            || MobileDraftImport::whereJsonContains('media', ['path' => $path])->exists();
    }
}
