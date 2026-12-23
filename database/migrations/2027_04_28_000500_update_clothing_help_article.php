<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 25d · The "Billy Isaac clothing and your clothing rank" help article: auto-ship is no
 * longer needed for clothing, and the month-end retail bonus is mentioned. Only the starter sentence is
 * replaced, so wording staff have edited is left alone.
 */
return new class extends Migration
{
    private const OLD = ['en' => 'Members with Books auto-ship can take part in the clothing side of the plan.', 'es' => 'Los miembros con envío automático de Libros pueden participar en la parte de ropa del plan.'];

    private const NEW = ['en' => 'Members with a Books purchase in the cycle (one-time or auto-ship) can take part in the clothing side of the plan, and every member earns a month-end retail bonus on customer orders through their link.', 'es' => 'Los miembros con una compra de Libros en el ciclo (única o por envío automático) pueden participar en la parte de ropa del plan, y todos los miembros ganan un bono minorista de fin de mes por los pedidos de clientes hechos con su enlace.'];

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
        $row = DB::table('help_articles')->where('slug', 'clothing-and-cp-rank')->first();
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
