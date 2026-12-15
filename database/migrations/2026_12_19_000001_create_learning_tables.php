<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Free lessons (switch "learning"): courses in one language each, lessons by SMS at the learner's pace.
        Schema::create('learn_courses', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 80)->unique();
            $t->string('lang', 2)->default('sw');
            $t->string('title', 160);
            $t->string('summary', 300)->nullable();
            $t->string('level', 12)->nullable();       // Subscriber::PROFILE level: beginner | some | working
            $t->string('interest', 12)->nullable();    // Subscriber::PROFILE interests
            $t->unsignedTinyInteger('drip_days')->default(3);
            $t->string('status', 10)->default('draft'); // draft | published
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });
        Schema::create('learn_lessons', function (Blueprint $t) {
            $t->id();
            $t->foreignId('learn_course_id')->constrained('learn_courses')->cascadeOnDelete();
            $t->string('slug', 80);
            $t->string('title', 160);
            $t->string('summary', 300)->nullable();
            $t->text('body')->nullable();               // Markdown
            $t->string('video_url', 300)->nullable();
            $t->unsignedSmallInteger('minutes')->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamp('published_at')->nullable();  // null = draft; in the future = scheduled
            $t->timestamps();
            $t->unique(['learn_course_id', 'slug'], 'learn_lessons_slug');
        });
        Schema::create('learn_enrolments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('subscriber_id')->constrained('subscribers')->cascadeOnDelete();
            $t->foreignId('learn_course_id')->constrained('learn_courses')->cascadeOnDelete();
            $t->unsignedBigInteger('last_lesson_id')->nullable();
            $t->unsignedSmallInteger('sent_count')->default(0);
            $t->timestamp('next_at')->nullable();
            $t->string('stop_token', 32)->unique();
            $t->timestamp('stopped_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
            $t->unique(['subscriber_id', 'learn_course_id'], 'learn_enrol_once');
            $t->index('next_at', 'learn_enrol_due');
        });
        Schema::table('campaign_messages', function (Blueprint $t) {
            $t->json('profile')->nullable()->after('learners_only');   // {"level": "...", "interest": "..."}
        });
    }

    public function down(): void
    {
        Schema::table('campaign_messages', fn (Blueprint $t) => $t->dropColumn('profile'));
        Schema::dropIfExists('learn_enrolments');
        Schema::dropIfExists('learn_lessons');
        Schema::dropIfExists('learn_courses');
    }
};
