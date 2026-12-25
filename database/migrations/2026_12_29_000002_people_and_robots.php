<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', fn (Blueprint $t) => $t->boolean('human')->default(false));   // someone touched, scrolled, typed or moved the mouse
        DB::table('visits')->where(fn ($q) => $q->where('whatsapp', true)->orWhere('called', true)->orWhere('left_number', true))->update(['human' => true]);
        Schema::create('robot_hits', function (Blueprint $t) {
            $t->id();
            $t->date('day');
            $t->string('name', 40);
            $t->string('kind', 20);
            $t->unsignedInteger('n')->default(0);
            $t->unique(['day', 'name'], 'robot_hits_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('robot_hits');
        Schema::table('visits', fn (Blueprint $t) => $t->dropColumn('human'));
    }
};
