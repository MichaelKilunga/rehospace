<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RehoSpace accounts: one per customer (business owner), keyed by phone, and the products each one uses.
 * Other parts of the hub (the communication workspace, payments) point at customers.id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 15)->unique();       // 255XXXXXXXXX, the key
            $table->string('name', 120)->nullable();
            $table->string('business_name', 160)->nullable();
            $table->string('email', 190)->nullable()->unique();
            $table->string('password')->nullable();      // only once the customer sets one
            $table->string('lang', 2)->default('sw');
            $table->string('source', 20)->default('signup'); // signup, app, staff
            $table->text('notes')->nullable();           // staff only
            $table->boolean('blocked')->default(false);
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('customer_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('product_key', 30);           // rehopos, pillpointone, pushsms, daycare, afyadigito, workspace, ...
            $table->string('external_ref', 100)->nullable(); // the account's id inside that product
            $table->string('label', 160)->nullable();    // the shop / pharmacy / school name there
            $table->string('plan', 60)->nullable();
            $table->string('status', 20)->default('active'); // trial, active, expired, suspended, cancelled
            $table->timestamp('expires_at')->nullable();
            $table->string('open_url', 255)->nullable();
            $table->json('meta')->nullable();
            $table->string('linked_by', 20)->default('app'); // app, staff, auto
            $table->timestamp('reported_at')->nullable();   // last time the product told us about it
            $table->timestamps();
            $table->unique(['product_key', 'external_ref']);
            $table->index(['customer_id', 'product_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_products');
        Schema::dropIfExists('customers');
    }
};
