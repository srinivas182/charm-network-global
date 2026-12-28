<?php

declare(strict_types=1);

namespace App\Domain\Website;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Website pictures. Every upload is decoded and saved again (photos as JPEG, graphics with
 * transparency as PNG), at most 2,000 px wide, which also strips hidden data such as location.
 */
final class MediaLibrary
{
    public const DISK = 'public';

    public const MAX_WIDTH = 2000;

    public function __construct(private readonly AuditLogger $audit) {}

    public function store(User $by, UploadedFile $file, string $alt = ''): SiteMedia
    {
        $path = $file->getRealPath();
        $info = $path === false ? false : @getimagesize($path);
        if ($path === false || $info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
            throw new InvalidArgumentException('Use a JPG, PNG, WebP, or GIF picture.');
        }
        if ($info[0] < 200 || $info[1] < 120) {
            throw new InvalidArgumentException('That picture is too small. Use one at least 200 pixels wide.');
        }
        if ($info[0] * $info[1] > 40_000_000) {
            throw new InvalidArgumentException('That picture is too large. Use one under 40 megapixels.');
        }

        $data = file_get_contents($path);
        $image = $data === false ? false : @imagecreatefromstring($data);
        if ($image === false) {
            throw new InvalidArgumentException('That picture could not be read. Try another one.');
        }

        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data($path);
            $rotate = match (is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1) {
                3 => 180, 6 => -90, 8 => 90, default => 0
            };
            if ($rotate !== 0) {
                $rotated = imagerotate($image, $rotate, 0);
                $image = $rotated === false ? $image : $rotated;
            }
        }

        $w = imagesx($image);
        $h = imagesy($image);
        if ($w > self::MAX_WIDTH) {
            $scaled = imagescale($image, self::MAX_WIDTH, max(1, intdiv($h * self::MAX_WIDTH + intdiv($w, 2), $w)));
            $image = $scaled === false ? $image : $scaled;
            $w = imagesx($image);
            $h = imagesy($image);
        }

        $transparent = in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true) && $this->hasTransparency($image);
        ob_start();
        if ($transparent) {
            imagesavealpha($image, true);
            imagepng($image, null, 8);
        } else {
            $flat = imagecreatetruecolor($w, $h);
            imagefill($flat, 0, 0, (int) imagecolorallocate($flat, 255, 255, 255));
            imagecopy($flat, $image, 0, 0, 0, 0, $w, $h);
            imageinterlace($flat, true);
            imagejpeg($flat, null, 84);
        }
        $bytes = (string) ob_get_clean();

        $ext = $transparent ? 'png' : 'jpg';
        $name = 'site-media/'.Str::random(24).'.'.$ext;
        Storage::disk(self::DISK)->put($name, $bytes);

        $media = SiteMedia::query()->create([
            'path' => $name,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime' => $transparent ? 'image/png' : 'image/jpeg',
            'size' => strlen($bytes),
            'width' => $w,
            'height' => $h,
            'alt' => Blocks::text($alt, 200),
            'uploaded_by' => $by->id,
        ]);
        $this->audit->record('website.media_uploaded', $media, 'Picture added to the website library', ['name' => $media->original_name], $by);

        return $media;
    }

    public function describe(User $by, SiteMedia $media, string $alt): void
    {
        $media->forceFill(['alt' => Blocks::text($alt, 200)])->save();
        $this->audit->record('website.media_described', $media, 'Picture description changed', [], $by);
    }

    public function delete(User $by, SiteMedia $media): void
    {
        $url = $media->url();
        $uses = fn (mixed $content): bool => str_contains((string) json_encode($content, JSON_UNESCAPED_SLASHES), $url);
        $inUse = SitePage::query()->get(['draft', 'published'])->contains(fn (SitePage $p): bool => $uses($p->draft) || $uses($p->published))
            || BlogPost::query()->get(['draft', 'cover'])->contains(fn (BlogPost $p): bool => $p->cover === $url || $uses($p->draft));
        if ($inUse) {
            throw new InvalidArgumentException('This picture is used on a page or post. Remove it there first.');
        }

        Storage::disk(self::DISK)->delete($media->path);
        $this->audit->record('website.media_deleted', 'site_media', 'Picture removed from the website library', ['name' => $media->original_name], $by);
        $media->delete();
    }

    private function hasTransparency(\GdImage $image): bool
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $step = max(1, intdiv(max($w, $h), 64));
        for ($x = 0; $x < $w; $x += $step) {
            for ($y = 0; $y < $h; $y += $step) {
                if (((imagecolorat($image, $x, $y) >> 24) & 0x7F) > 0) {
                    return true;
                }
            }
        }

        return false;
    }
}
