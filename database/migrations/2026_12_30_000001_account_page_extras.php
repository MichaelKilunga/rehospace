<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The account page (phase 2): "More from RehoSpace" can be hidden; expiry reminders are sent once per date. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('hide_more')->default(false);
            $table->boolean('reminders_off')->default(false);
        });
        Schema::table('customer_products', function (Blueprint $table) {
            $table->string('reminded_key', 40)->nullable(); // "7:2027-01-31": the 7-day reminder for that expiry date went out
        });
    }

    public function down(): void
    {
        Schema::table('customer_products', fn (Blueprint $t) => $t->dropColumn('reminded_key'));
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn(['hide_more', 'reminders_off']));
    }
};
