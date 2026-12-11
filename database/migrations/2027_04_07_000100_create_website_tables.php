<?php

use App\Domain\Website\WebsiteDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 23d · Corporate website builder: pages, blog posts and the media library, with default content. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_media', function (Blueprint $table) {
            $table->id();
            $table->string('path')->unique();
            $table->string('original_name', 255);
            $table->string('mime', 40);
            $table->unsignedInteger('size');
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->string('alt', 200)->default('');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('site_pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('kind', 12)->default('page'); // home | page | legal
            $table->json('draft');
            $table->json('published')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->string('nav', 8)->default('none'); // none | header | footer
            $table->unsignedSmallInteger('nav_order')->default(100);
            $table->boolean('needs_review')->default(false); // legal text waiting for CNG's counsel
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('blog_posts', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('category', 60)->nullable()->index();
            $table->string('author_name', 80);
            $table->string('cover', 255)->nullable();
            $table->json('draft');
            $table->json('published')->nullable();
            $table->timestamp('published_at')->nullable()->index();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        app(WebsiteDefaults::class)->install();
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_posts');
        Schema::dropIfExists('site_pages');
        Schema::dropIfExists('site_media');
    }
};
