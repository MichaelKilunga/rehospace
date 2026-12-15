<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Partners (work for clients under the RehoSpace name) and talent (people companies can hire).
        Schema::create('professionals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('subscriber_id')->constrained('subscribers');
            $t->string('kind', 8);                     // partner | talent
            $t->string('status', 10)->default('applied'); // applied | approved (partner must sign) | active | paused | declined
            $t->string('slug', 80)->unique();
            $t->string('name', 80);
            $t->string('headline', 120);
            $t->string('skills', 300);                 // comma separated
            $t->string('city', 60)->nullable();
            $t->text('about')->nullable();
            $t->string('portfolio_url', 300)->nullable();
            $t->text('references')->nullable();        // staff only
            $t->boolean('public_ok')->default(false);  // the person's own consent to be shown
            $t->timestamp('consent_at')->nullable();
            $t->string('note', 500)->nullable();       // staff only
            $t->decimal('share_percent', 5, 2)->nullable();   // the partner's part of each job
            $t->string('agreement_lang', 2)->nullable();
            $t->mediumText('agreement_text')->nullable();     // exactly what was signed
            $t->string('agreement_hash', 64)->nullable();
            $t->timestamp('agreed_at')->nullable();
            $t->timestamps();
            $t->unique(['subscriber_id', 'kind'], 'professionals_once');
            $t->index(['kind', 'status'], 'professionals_status');
        });
        Schema::table('client_orders', function (Blueprint $t) {
            $t->decimal('partner_percent', 5, 2)->nullable();   // the share agreed when the job was given
        });
    }

    public function down(): void
    {
        Schema::table('client_orders', fn (Blueprint $t) => $t->dropColumn('partner_percent'));
        Schema::dropIfExists('professionals');
    }
};
