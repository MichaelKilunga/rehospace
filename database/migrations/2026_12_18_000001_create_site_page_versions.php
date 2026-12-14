<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Website editor: every saved draft and published copy of a public page or of the header/footer.
        Schema::create('site_page_versions', function (Blueprint $t) {
            $t->id();
            $t->string('lang', 2);
            $t->string('page', 60);              // "about", "_head" (header & menu), "_footer"
            $t->longText('html');
            $t->string('title', 250)->nullable();
            $t->string('description', 400)->nullable();
            $t->string('status', 12)->default('draft');   // draft | published | archived
            $t->unsignedBigInteger('base_id')->nullable();   // the live version the draft started from
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('note', 200)->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->index(['lang', 'page', 'status'], 'spv_page_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_page_versions');
    }
};
