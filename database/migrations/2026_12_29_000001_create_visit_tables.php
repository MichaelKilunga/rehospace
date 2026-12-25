<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visits', function (Blueprint $t) {
            $t->id();
            $t->string('visitor', 32)->default('');      // scrambled address + browser; blanked after 100 days
            $t->date('day');                              // East Africa time, like the hour
            $t->unsignedTinyInteger('hour');
            $t->timestamp('started_at')->nullable();
            $t->timestamp('last_at')->nullable();
            $t->string('country', 2)->nullable();
            $t->string('city', 80)->nullable();
            $t->string('device', 10);
            $t->string('system', 12);
            $t->string('source', 24);
            $t->string('source_host', 80)->nullable();
            $t->string('post_code', 16)->nullable();
            $t->string('landing', 120);
            $t->string('exit_page', 120);
            $t->unsignedInteger('pages')->default(0);
            $t->unsignedInteger('seconds')->default(0);
            $t->boolean('whatsapp')->default(false);
            $t->boolean('called')->default(false);
            $t->boolean('left_number')->default(false);
            $t->index(['visitor', 'last_at'], 'visits_visitor_last');
            $t->index('started_at', 'visits_started');
            $t->index('last_at', 'visits_last');
        });
        Schema::create('visit_pages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('visit_id')->constrained('visits')->cascadeOnDelete();
            $t->string('view_key', 24)->unique('visit_pages_key');
            $t->string('page', 120);
            $t->unsignedInteger('seconds')->default(0);
            $t->timestamp('created_at')->nullable();
            $t->index('created_at', 'visit_pages_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_pages');
        Schema::dropIfExists('visits');
    }
};
