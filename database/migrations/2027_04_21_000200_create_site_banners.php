<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 25g · CNG-approved banners and messages members can place on their website. Staff write
 * them (English and Spanish) on A19; members choose one and move it, but cannot reword it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_banners', function (Blueprint $table) {
            $table->id();
            $table->json('title');                       // {"en": "...", "es": "..."}
            $table->json('text');
            $table->string('tone', 20)->default('accent'); // accent, dark, light, celebrate
            $table->string('cta', 20)->nullable();         // books, shop, join, contact
            $table->boolean('active')->default(true);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        $now = now();
        $rows = [
            [['en' => 'New from Billy Isaac', 'es' => 'Lo nuevo de Billy Isaac'], ['en' => 'The latest pieces of the Billy Isaac collection are here. Have a look.', 'es' => 'Las nuevas prendas de la colección Billy Isaac ya están aquí. Échales un vistazo.'], 'accent', 'shop'],
            [['en' => 'A book worth sharing', 'es' => 'Un libro para compartir'], ['en' => 'Every Books Package is printed for you and delivered to your door.', 'es' => 'Cada paquete de libros se imprime para ti y llega a tu puerta.'], 'light', 'books'],
            [['en' => 'Gifts for the season', 'es' => 'Regalos de temporada'], ['en' => 'Books and Billy Isaac clothing make thoughtful gifts.', 'es' => 'Los libros y la ropa Billy Isaac son regalos con mucho cariño.'], 'celebrate', 'shop'],
            [['en' => 'Thank you for your support', 'es' => 'Gracias por tu apoyo'], ['en' => 'Every order through my page supports my small business. Questions? Ask me anytime.', 'es' => 'Cada pedido desde mi página apoya mi pequeño negocio. ¿Preguntas? Escríbeme cuando quieras.'], 'dark', 'contact'],
        ];
        foreach ($rows as $i => [$title, $text, $tone, $cta]) {
            DB::table('site_banners')->insert(['title' => json_encode($title), 'text' => json_encode($text), 'tone' => $tone, 'cta' => $cta, 'active' => true, 'sort' => $i, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('site_banners');
    }
};
