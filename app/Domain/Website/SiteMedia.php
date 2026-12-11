<?php

declare(strict_types=1);

namespace App\Domain\Website;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An image in the website media library (re-encoded on upload, served from /storage/site-media).
 *
 * @property int $id
 * @property string $path
 * @property string $original_name
 * @property string $mime
 * @property int $size
 * @property int $width
 * @property int $height
 * @property string $alt
 * @property int|null $uploaded_by
 * @property Carbon $created_at
 */
final class SiteMedia extends Model
{
    protected $table = 'site_media';

    protected $guarded = [];

    public function url(): string
    {
        return '/storage/'.$this->path;
    }
}
