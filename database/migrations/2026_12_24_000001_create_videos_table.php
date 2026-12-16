<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('videos', function (Blueprint $t) {
            $t->id();
            $t->string('code', 16)->unique();
            $t->string('title');
            $t->string('summary', 300)->nullable();
            $t->string('product', 20)->default('rehospace');
            $t->string('lang', 2)->default('sw');
            $t->text('script')->nullable();          // what to say and show, for the person recording
            $t->string('youtube_url')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });
        Schema::table('posts', fn (Blueprint $t) => $t->string('youtube_url')->nullable()->after('media'));
    }

    public function down(): void
    {
        Schema::table('posts', fn (Blueprint $t) => $t->dropColumn('youtube_url'));
        Schema::dropIfExists('videos');
    }
};
