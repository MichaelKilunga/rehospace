<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per server snapshot (every 5 min, kept 30 days): trends and the disk-full forecast.
        Schema::create('server_samples', function (Blueprint $t) {
            $t->id();
            $t->timestamp('taken_at')->unique();
            $t->decimal('cpu_pct', 5, 1)->default(0);
            $t->decimal('load1', 6, 2)->default(0);
            $t->decimal('mem_pct', 5, 1)->default(0);
            $t->decimal('swap_pct', 5, 1)->default(0);
            $t->unsignedBigInteger('disk_used')->default(0);
            $t->unsignedBigInteger('disk_size')->default(0);
            $t->unsignedBigInteger('net_rx')->default(0);
            $t->unsignedBigInteger('net_tx')->default(0);
            $t->unsignedSmallInteger('problems')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('server_samples');
    }
};
