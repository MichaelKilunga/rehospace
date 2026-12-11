<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 'download_pillpointone' is 21 characters; the column held 16.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', fn (Blueprint $t) => $t->string('cta', 32)->default('whatsapp')->change());
    }

    public function down(): void
    {
        Schema::table('posts', fn (Blueprint $t) => $t->string('cta', 16)->default('whatsapp')->change());
    }
};
