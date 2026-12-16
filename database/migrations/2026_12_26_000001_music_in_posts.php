<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('music_tracks', function (Blueprint $t) {
            $t->id();
            $t->string('title', 150);
            $t->string('artist', 150)->nullable();
            $t->string('file');                             // under storage/app/private/music
            $t->string('licence', 500);                     // where our right to use it comes from
            $t->boolean('meta_only')->default(false);       // e.g. Meta Sound Collection: Facebook and Instagram only
            $t->unsignedSmallInteger('start_at')->default(0); // second where the good part starts
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::table('posts', function (Blueprint $t) {
            $t->string('music', 20)->nullable();            // null = choose for me, "none", or a track id
            $t->json('music_media')->nullable();            // the copy with music: path, key, from, meta_only
        });
    }

    public function down(): void
    {
        Schema::table('posts', fn (Blueprint $t) => $t->dropColumn(['music', 'music_media']));
        Schema::dropIfExists('music_tracks');
    }
};
