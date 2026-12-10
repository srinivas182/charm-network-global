<?php

use App\Domain\Admin\Capability;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sprint 17: training academy (courses, lessons, progress, certificates). Texts are stored per language. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->json('title');                                  // {"en": "...", "es": "..."}
            $table->json('summary');
            $table->string('path', 20)->default('general');         // start, compliance, general
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('status', 12)->default('draft');         // draft, published
            $table->boolean('required')->default(false);            // required before publishing a website (setting)
            $table->json('flags')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->json('title');
            $table->json('body');
            $table->string('video_url', 200)->nullable();
            $table->unsignedSmallInteger('minutes')->default(5);
            $table->json('quiz')->nullable();                        // [{q: {en, es}, options: [{en, es}], answer: int}]
            $table->timestamps();

            $table->index(['course_id', 'position']);
        });

        Schema::create('lesson_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lesson_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('score')->nullable();       // last quiz score, percent
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['member_id', 'lesson_id']);
        });

        Schema::create('course_completions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('certificate', 16)->unique();
            $table->timestamp('completed_at');

            $table->unique(['member_id', 'course_id']);
        });

        $row = DB::table('staff_roles')->where('slug', 'compliance')->first(['id', 'capabilities']);
        if ($row !== null) {
            $caps = json_decode((string) $row->capabilities, true) ?: [];
            if (! in_array(Capability::ManageAcademy->value, $caps, true)) {
                $caps[] = Capability::ManageAcademy->value;
                DB::table('staff_roles')->where('id', $row->id)->update(['capabilities' => json_encode(array_values($caps))]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('course_completions');
        Schema::dropIfExists('lesson_progress');
        Schema::dropIfExists('lessons');
        Schema::dropIfExists('courses');
    }
};
