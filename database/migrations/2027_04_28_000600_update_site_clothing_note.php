<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 25d · Member links now take 20% off (personal code), so the starter clothing note
 * "You pay the same price" is no longer true. Only that exact starter sentence is replaced, in the
 * draft and the live page; anything a member wrote themselves is left alone.
 */
return new class extends Migration
{
    private const SWAPS = [
        'Shop the collection through my link. You pay the same price.' => 'Shop the collection through my link: my member code takes 20% off.',
        'Compra la colección a través de mi enlace. Pagas el mismo precio.' => 'Compra la colección a través de mi enlace: mi código de miembro te da un 20% de descuento.',
    ];

    public function up(): void
    {
        $this->swap(self::SWAPS);
    }

    public function down(): void
    {
        $this->swap(array_flip(self::SWAPS));
    }

    /** @param  array<string, string>  $swaps */
    private function swap(array $swaps): void
    {
        if (! Schema::hasTable('member_sites')) {
            return;
        }
        DB::table('member_sites')->orderBy('id')->chunkById(200, function ($rows) use ($swaps): void {
            foreach ($rows as $row) {
                $changes = [];
                foreach (['draft', 'live'] as $column) {
                    $content = json_decode((string) $row->{$column}, true);
                    if (! is_array($content) || ! is_array($content['sections'] ?? null)) {
                        continue;
                    }
                    $changed = false;
                    foreach ($content['sections'] as &$section) {
                        $note = $section['data']['note'] ?? null;
                        if (($section['type'] ?? null) === 'clothing' && is_string($note) && isset($swaps[$note])) {
                            $section['data']['note'] = $swaps[$note];
                            $changed = true;
                        }
                    }
                    unset($section);
                    if ($changed) {
                        $changes[$column] = json_encode($content, JSON_UNESCAPED_UNICODE);
                    }
                }
                if ($changes !== []) {
                    DB::table('member_sites')->where('id', $row->id)->update($changes);
                }
            }
        });
    }
};
