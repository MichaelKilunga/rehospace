<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Learning store: products (e-books, Familia Pro, mentorship), orders paid by Snippe, coupons, and a download log. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_products', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 80)->unique();
            $t->string('type', 12);                       // ebook | membership | session
            $t->string('title_sw', 160);
            $t->string('title_en', 160);
            $t->string('summary_sw', 300)->nullable();
            $t->string('summary_en', 300)->nullable();
            $t->text('body_sw')->nullable();
            $t->text('body_en')->nullable();
            $t->unsignedInteger('price_tzs');
            $t->string('cover', 190)->nullable();          // public/media/store/...
            $t->string('file_key', 190)->nullable();       // private file on R2 (e-books)
            $t->string('file_name', 190)->nullable();
            $t->unsignedBigInteger('file_size')->nullable();
            $t->string('sample_key', 190)->nullable();     // optional free sample on R2
            $t->unsignedSmallInteger('membership_days')->nullable();
            $t->boolean('in_pro')->default(false);         // included in Familia Pro
            $t->boolean('active')->default(false);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('store_coupons', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->unsignedTinyInteger('percent')->nullable();
            $t->unsignedInteger('amount_off')->nullable();
            $t->foreignId('store_product_id')->nullable()->constrained('store_products')->nullOnDelete();
            $t->unsignedInteger('max_uses')->nullable();
            $t->unsignedInteger('used')->default(0);
            $t->timestamp('expires_at')->nullable();
            $t->boolean('active')->default(true);
            $t->string('note', 120)->nullable();
            $t->timestamps();
        });

        Schema::create('store_orders', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 24)->unique();
            $t->foreignId('subscriber_id')->constrained('subscribers');
            $t->foreignId('store_product_id')->constrained('store_products');
            $t->foreignId('store_coupon_id')->nullable()->constrained('store_coupons')->nullOnDelete();
            $t->unsignedInteger('price_tzs');
            $t->unsignedInteger('discount_tzs')->default(0);
            $t->unsignedInteger('amount_tzs');
            $t->string('phone', 20);                       // number that pays
            $t->string('status', 16)->default('pending');  // pending | completed | failed | expired | amount_mismatch | refunded
            $t->string('gateway_reference', 80)->nullable();
            $t->json('gateway_response')->nullable();
            $t->string('ref', 16)->nullable();             // post code that brought the buyer
            $t->timestamp('completed_at')->nullable();
            $t->timestamp('refunded_at')->nullable();
            $t->string('refund_note', 200)->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at'], 'store_orders_status');
        });

        Schema::create('store_downloads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('subscriber_id')->constrained('subscribers')->cascadeOnDelete();
            $t->foreignId('store_product_id')->constrained('store_products')->cascadeOnDelete();
            $t->boolean('stamped')->default(false);
            $t->boolean('by_admin')->default(false);       // while the owner was viewing as this member
            $t->string('ip_hash', 64)->nullable();
            $t->timestamp('created_at')->nullable();
        });

        Schema::table('subscribers', function (Blueprint $t) {
            $t->timestamp('pro_until')->nullable()->after('unsubscribed_at');
            $t->timestamp('last_login_at')->nullable()->after('pro_until');
        });
    }

    public function down(): void
    {
        Schema::table('subscribers', fn (Blueprint $t) => $t->dropColumn(['pro_until', 'last_login_at']));
        Schema::dropIfExists('store_downloads');
        Schema::dropIfExists('store_orders');
        Schema::dropIfExists('store_coupons');
        Schema::dropIfExists('store_products');
    }
};
