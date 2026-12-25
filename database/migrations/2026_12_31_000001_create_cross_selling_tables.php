<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 4, cross-selling: offers (rules), bundles, referrals, and who was told about what. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offers', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);                       // admin name
            $t->string('product_key', 30);                 // what is suggested
            $t->json('has')->nullable();                   // customer must use one of these (empty = anyone)
            $t->string('meta_key', 40)->nullable();        // e.g. receipts_month
            $t->unsignedInteger('meta_min')->nullable();   // ... at least this much on one of their products
            $t->string('headline_sw', 120);
            $t->string('body_sw', 300)->nullable();
            $t->string('headline_en', 120)->nullable();
            $t->string('body_en', 300)->nullable();
            $t->string('url', 255)->nullable();            // empty = the product's own trial / sign-up page
            $t->boolean('trial')->default(true);           // "Jaribu bure siku 7"
            $t->string('sms_sw', 300)->nullable();         // offer SMS text
            $t->boolean('active')->default(false);
            $t->integer('sort')->default(0);
            $t->timestamps();
        });
        Schema::create('offer_hides', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['customer_id', 'offer_id']);
        });
        Schema::create('offer_contacts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('offer_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('bundle_id')->nullable();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->string('channel', 12);                     // tap | sms | whatsapp | call | bundle
            $t->string('result', 200)->nullable();
            $t->foreignId('user_id')->nullable();          // staff who called
            $t->timestamps();
            $t->index(['offer_id', 'channel']);
        });
        Schema::create('bundles', function (Blueprint $t) {
            $t->id();
            $t->string('name_sw', 120);
            $t->string('name_en', 120)->nullable();
            $t->json('products');
            $t->decimal('discount_percent', 5, 2)->default(0);
            $t->string('note_sw', 300)->nullable();
            $t->string('note_en', 300)->nullable();
            $t->boolean('active')->default(false);
            $t->timestamps();
        });
        Schema::create('referrals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('referrer_id')->constrained('customers')->cascadeOnDelete();
            $t->foreignId('referred_id')->unique()->constrained('customers')->cascadeOnDelete();
            $t->string('status', 10)->default('waiting');  // waiting | earned | given
            $t->unsignedInteger('credits')->default(0);
            $t->string('product_key', 30)->nullable();     // what the referred business paid for
            $t->timestamp('earned_at')->nullable();
            $t->timestamp('given_at')->nullable();
            $t->foreignId('given_by')->nullable();
            $t->timestamps();
        });
        Schema::table('customers', function (Blueprint $t) {
            $t->boolean('offers_sms_off')->default(false);
            $t->boolean('whatsapp_ok')->default(false);
            $t->string('ref_code', 10)->nullable()->unique();
            $t->string('stop_token', 16)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $t) {
            $t->dropUnique(['ref_code']);
            $t->dropUnique(['stop_token']);
            $t->dropColumn(['offers_sms_off', 'whatsapp_ok', 'ref_code', 'stop_token']);
        });
        Schema::dropIfExists('referrals');
        Schema::dropIfExists('bundles');
        Schema::dropIfExists('offer_contacts');
        Schema::dropIfExists('offer_hides');
        Schema::dropIfExists('offers');
    }
};
