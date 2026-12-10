<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $t) {
            // [{q, a}] shown at the end of an article and sent to Google as FAQPage data.
            $t->json('faq')->nullable()->after('body');
            // The search question the article answers (for the admin and the page's H1 note).
            $t->string('search_query')->nullable()->after('faq');
        });
    }

    public function down(): void
    {
        Schema::table('posts', fn (Blueprint $t) => $t->dropColumn(['faq', 'search_query']));
    }
};
