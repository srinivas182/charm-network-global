<?php

declare(strict_types=1);

namespace App\Domain\Members;

use App\Domain\Sites\SitePhoto;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Profile pictures for members and staff (tester round 24 Dec). Cleaned the same way as website
 * photos: upright, square, 400 px, re-saved as JPEG so hidden data such as location is removed.
 * They are shown only to signed-in people (the team tree, the sidebar, staff screens).
 */
final class ProfilePhotos
{
    public const SIZE = 400;

    public function __construct(private readonly SitePhoto $photos) {}

    public function set(User $user, UploadedFile $file): string
    {
        $path = $this->photos->storeIn("avatars/{$user->id}", $file, self::SIZE, 200);
        $old = $user->avatarPath();
        $user->forceFill(['avatar_path' => $path])->save();

        if ($old !== null && $old !== $path) {
            Storage::disk(SitePhoto::DISK)->delete($old);
        }

        return $path;
    }

    public function remove(User $user): void
    {
        $old = $user->avatarPath();
        if ($old !== null) {
            Storage::disk(SitePhoto::DISK)->delete($old);
        }

        $user->forceFill(['avatar_path' => null])->save();
    }

    /** The URL of a stored picture, or null. Only paths this class wrote are accepted. */
    public static function url(int $userId, mixed $path): ?string
    {
        if (! is_string($path) || preg_match('#^avatars/'.$userId.'/([A-Za-z0-9]{24}\.jpg)$#', $path, $m) !== 1) {
            return null;
        }

        return route('avatar', ['user' => $userId, 'file' => $m[1]], false);
    }
}
