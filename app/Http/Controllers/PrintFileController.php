<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Commerce\Product;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves the book's PDFs to Lulu through a signed link that expires (never public).
 */
final class PrintFileController
{
    public function __invoke(Product $product, string $kind): StreamedResponse
    {
        $path = match ($kind) {
            'interior' => $product->interior_path,
            'cover' => $product->cover_path,
            default => null,
        };

        abort_if($path === null || ! Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, "{$product->sku}-{$kind}.pdf");
    }
}
