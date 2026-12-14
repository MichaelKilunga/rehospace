<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reho Academy: three tracks (Reho Kids, Reho College, Reho Pro Career), learners (children added by a parent,
 * or the member themselves), courses and lessons, progress, school terms, and subscription payments.
 * A child has no phone: a username and PIN, managed by the parent. Only first name, age group and school level are kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academy_tracks', function (Blueprint $t) {
            $t->id();
            $t->string('key', 12)->unique();                 // kids | college | career
            $t->string('name_sw', 80);
            $t->string('name_en', 80);
            $t->string('summary_sw', 300)->nullable();
            $t->string('summary_en', 300)->nullable();
            $t->text('body_sw')->nullable();
            $t->text('body_en')->nullable();
            $t->unsignedInteger('price_month_tzs')->nullable();
            $t->unsignedInteger('price_term_tzs')->nullable();
            $t->unsignedTinyInteger('sibling_discount')->default(0);   // % off each extra child in one payment
            $t->unsignedTinyInteger('live_day')->nullable();           // 0 Sunday .. 6 Saturday
            $t->string('live_time', 5)->nullable();                    // HH:MM, Dar es Salaam time
            $t->unsignedSmallInteger('live_minutes')->default(60);
            $t->string('meet_url', 190)->nullable();
            $t->boolean('active')->default(false);
            $t->unsignedTinyInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('academy_terms', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60);
            $t->date('starts_on');
            $t->date('ends_on');
            $t->timestamps();
        });

        Schema::create('academy_learners', function (Blueprint $t) {
            $t->id();
            $t->foreignId('subscriber_id')->constrained('subscribers');   // the parent, or the learner themselves
            $t->foreignId('academy_track_id')->constrained('academy_tracks');
            $t->boolean('is_child')->default(false);
            $t->string('first_name', 40);
            $t->string('age_group', 10)->nullable();                     // 7-12 | 13-17
            $t->string('school_level', 40)->nullable();
            $t->string('username', 30)->nullable()->unique();
            $t->string('pin_hash')->nullable();
            $t->unsignedTinyInteger('pin_failures')->default(0);
            $t->timestamp('locked_until')->nullable();
            $t->unsignedInteger('session_epoch')->default(0);
            $t->timestamp('paid_until')->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->index(['academy_track_id', 'paid_until'], 'academy_learners_paid');
        });

        Schema::create('academy_courses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('academy_track_id')->constrained('academy_tracks');
            $t->string('title_sw', 160);
            $t->string('title_en', 160);
            $t->string('summary_sw', 300)->nullable();
            $t->string('summary_en', 300)->nullable();
            $t->boolean('published')->default(false);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('academy_lessons', function (Blueprint $t) {
            $t->id();
            $t->foreignId('academy_course_id')->constrained('academy_courses')->cascadeOnDelete();
            $t->string('title_sw', 160);
            $t->string('title_en', 160);
            $t->text('body_sw')->nullable();
            $t->text('body_en')->nullable();
            $t->string('video_url', 300)->nullable();
            $t->string('file_key', 190)->nullable();      // private download on R2
            $t->string('file_name', 190)->nullable();
            $t->unsignedSmallInteger('minutes')->nullable();
            $t->boolean('published')->default(false);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('academy_progress', function (Blueprint $t) {
            $t->id();
            $t->foreignId('academy_learner_id')->constrained('academy_learners')->cascadeOnDelete();
            $t->foreignId('academy_lesson_id')->constrained('academy_lessons')->cascadeOnDelete();
            $t->timestamp('done_at');
            $t->unique(['academy_learner_id', 'academy_lesson_id'], 'academy_progress_once');
        });

        Schema::create('academy_orders', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 24)->unique();
            $t->foreignId('subscriber_id')->constrained('subscribers');
            $t->string('period', 8);                         // month | term
            $t->foreignId('academy_term_id')->nullable()->constrained('academy_terms')->nullOnDelete();
            $t->json('lines');                               // [{learner_id, track_id, price}]
            $t->foreignId('store_coupon_id')->nullable()->constrained('store_coupons')->nullOnDelete();
            $t->unsignedInteger('price_tzs');
            $t->unsignedInteger('discount_tzs')->default(0);
            $t->unsignedInteger('amount_tzs');
            $t->string('phone', 20);
            $t->string('status', 16)->default('pending');
            $t->string('gateway_reference', 80)->nullable();
            $t->json('gateway_response')->nullable();
            $t->string('ref', 16)->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamp('refunded_at')->nullable();
            $t->string('refund_note', 200)->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at'], 'academy_orders_status');
        });

        $now = now();
        DB::table('academy_tracks')->insert([
            ['key' => 'kids', 'name_sw' => 'Reho Kids', 'name_en' => 'Reho Kids', 'sort' => 1, 'sibling_discount' => 10,
                'summary_sw' => 'Watoto wa miaka 7 hadi 17 wanajifunza kompyuta, mantiki na coding hatua kwa hatua. Mzazi anafuatilia maendeleo.',
                'summary_en' => 'Children aged 7 to 17 learn computers, logic and coding step by step. Parents follow the progress.', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'college', 'name_sw' => 'Reho College', 'name_en' => 'Reho College', 'sort' => 2, 'sibling_discount' => 0,
                'summary_sw' => 'Kwa wanafunzi wa vyuo: programming kwa vitendo, miradi halisi na darasa la moja kwa moja kila wiki.',
                'summary_en' => 'For college students: hands-on programming, real projects and a live class every week.', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'career', 'name_sw' => 'Reho Pro Career', 'name_en' => 'Reho Pro Career', 'sort' => 3, 'sibling_discount' => 0,
                'summary_sw' => 'Kwa waliohitimu: miradi ya portfolio, mazoezi ya usaili na ujuzi unaotafutwa kazini.',
                'summary_en' => 'For graduates: portfolio projects, interview practice and the skills employers look for.', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('academy_orders');
        Schema::dropIfExists('academy_progress');
        Schema::dropIfExists('academy_lessons');
        Schema::dropIfExists('academy_courses');
        Schema::dropIfExists('academy_learners');
        Schema::dropIfExists('academy_terms');
        Schema::dropIfExists('academy_tracks');
    }
};
