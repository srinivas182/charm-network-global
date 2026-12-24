<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Domain\Members\ProfilePhotos;
use App\Domain\Sites\SitePhoto;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/** Profile picture in Settings › Profile, for members and staff (tester round 24 Dec). */
final class ProfilePhotoController
{
    public function store(Request $request, ProfilePhotos $photos): RedirectResponse
    {
        $request->validate(['photo' => ['required', 'file', 'max:8192', 'mimes:jpg,jpeg,png,webp']]);
        $user = $request->user() ?? abort(401);
        $file = $request->file('photo');
        abort_unless($file instanceof UploadedFile, 422);

        try {
            $photos->set($user, $file);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['photo' => __($e->getMessage())]);
        }

        return back()->with('status', __('Profile picture saved.'));
    }

    public function destroy(Request $request, ProfilePhotos $photos): RedirectResponse
    {
        $photos->remove($request->user() ?? abort(401));

        return back()->with('status', __('Profile picture removed.'));
    }

    /** Pictures are for signed-in people only; the file must be the user's current one. */
    public function show(User $user, string $file): Response
    {
        $path = "avatars/{$user->id}/{$file}";
        abort_unless($user->avatar_path === $path && Storage::disk(SitePhoto::DISK)->exists($path), 404);

        return response((string) Storage::disk(SitePhoto::DISK)->get($path), 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
