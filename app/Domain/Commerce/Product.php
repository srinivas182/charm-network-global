<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;

/**
 * The Books Package. Its price lives in the comp plan (rule 2); this record holds what
 * the printer needs: Lulu's product spec code and the interior and cover PDFs.
 *
 * @property int $id
 * @property string $sku
 * @property string $name
 * @property string|null $lulu_pod_package_id
 * @property string|null $interior_path
 * @property string|null $cover_path
 * @property bool $active
 */
final class Product extends Model
{
    public const BOOKS_SKU = 'BOOKS-PACKAGE';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public static function books(): self
    {
        return self::query()->firstOrCreate(['sku' => self::BOOKS_SKU], ['name' => 'Books Package', 'active' => true]);
    }

    public function isPrintReady(): bool
    {
        return $this->lulu_pod_package_id !== null && $this->interior_path !== null && $this->cover_path !== null;
    }

    /** A link Lulu can download the file from for the next 7 days. */
    public function fileUrl(string $kind): string
    {
        return URL::temporarySignedRoute('print-files', now()->addDays(7), ['product' => $this->id, 'kind' => $kind]);
    }
}
