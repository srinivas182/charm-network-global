<?php

declare(strict_types=1);

namespace App\Domain\Sites;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Member photos: turned upright, cropped square, resized to 800 px and saved again as JPEG,
 * which also removes hidden data such as the location the photo was taken.
 */
final class SitePhoto
{
    public const SIZE = 800;

    public const DISK = 'local';

    public function store(int $memberId, UploadedFile $file): string
    {
        return $this->storeIn("sites/{$memberId}", $file, self::SIZE, 300);
    }

    /**
     * Same processing for any square photo (also profile pictures, tester round 24 Dec).
     *
     * @param  int<1, max>  $size
     */
    public function storeIn(string $directory, UploadedFile $file, int $size, int $minimum): string
    {
        $path = $file->getRealPath();
        $info = $path === false ? false : @getimagesize($path);
        if ($path === false || $info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new InvalidArgumentException('Use a JPG, PNG, or WebP photo.');
        }
        if ($info[0] < $minimum || $info[1] < $minimum) {
            throw new InvalidArgumentException(__('That photo is too small. Use one at least :size × :size pixels.', ['size' => $minimum]));
        }

        $data = file_get_contents($path);
        $image = $data === false ? false : @imagecreatefromstring($data);
        if ($image === false) {
            throw new InvalidArgumentException('That photo could not be read. Try another one.');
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
        $side = min($w, $h);
        $square = imagecreatetruecolor($size, $size);
        imagecopyresampled($square, $image, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), $size, $size, $side, $side);

        ob_start();
        imagejpeg($square, null, 85);
        $jpeg = (string) ob_get_clean();

        $name = $directory.'/'.Str::random(24).'.jpg';
        Storage::disk(self::DISK)->put($name, $jpeg);

        return $name;
    }
}
