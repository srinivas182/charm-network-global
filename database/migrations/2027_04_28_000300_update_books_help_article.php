<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 25b · Auto-ship is optional from CNG's 23 Dec 2026 plan: the "How Books and auto-ship
 * work" help article no longer says auto-ship is needed for clothing. Only the starter sentence is
 * replaced, so wording staff have edited is left alone.
 */
return new class extends Migration
{
    private const OLD = ['en' => 'What it unlocks: one Books purchase in a cycle keeps you active and earning Books commissions for that cycle. Auto-ship also unlocks clothing earnings; a one-time purchase does not.', 'es' => 'Qué desbloquea: una compra de Libros en un ciclo te mantiene activo y ganando comisiones de Libros en ese ciclo. El envío automático también desbloquea las ganancias de ropa; una compra única no.'];

    private const NEW = ['en' => 'What it unlocks: one Books purchase in a cycle, one-time or auto-ship, keeps you active for that cycle, earning Books commissions and open for clothing earnings. Auto-ship is optional: it simply places that purchase for you.', 'es' => 'Qué desbloquea: una compra de Libros en un ciclo, única o por envío automático, te mantiene activo en ese ciclo, ganando comisiones de Libros y con acceso a las ganancias de ropa. El envío automático es opcional: solo hace esa compra por ti.'];

    public function up(): void
    {
        $this->swap(self::OLD, self::NEW);
    }

    public function down(): void
    {
        $this->swap(self::NEW, self::OLD);
    }

    /**
     * @param  array<string, string>  $from
     * @param  array<string, string>  $to
     */
    private function swap(array $from, array $to): void
    {
        if (! Schema::hasTable('help_articles')) {
            return;
        }
        $row = DB::table('help_articles')->where('slug', 'how-books-and-autoship-work')->first();
        if ($row === null) {
            return;
        }
        $body = json_decode((string) $row->body, true);
        if (! is_array($body)) {
            return;
        }
        foreach ($from as $lang => $old) {
            if (isset($body[$lang]) && is_string($body[$lang])) {
                $body[$lang] = str_replace($old, $to[$lang], $body[$lang]);
            }
        }
        DB::table('help_articles')->where('id', $row->id)->update(['body' => json_encode($body, JSON_UNESCAPED_UNICODE)]);
    }
};
