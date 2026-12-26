<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Central payments: RehoSpace's own income from every app (subscriptions, SMS top-ups, licences), taken by the hub. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hub_payments', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 40)->unique();          // ours, given to the app and sent to Snippe
            $t->string('app', 20);                          // rehopos | pillpointone | pushsms | daycare
            $t->string('kind', 20);                         // subscription | sms | wallet | licence
            $t->string('app_reference', 80)->nullable();    // the app's own payment id, for support
            $t->unsignedInteger('amount_tzs');
            $t->string('phone', 20);
            $t->string('description', 160)->nullable();
            $t->string('payer_name', 80)->nullable();
            $t->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $t->string('status', 20)->default('pending');   // pending | completed | failed | expired | amount_mismatch
            $t->string('gateway_reference', 80)->nullable()->index();
            $t->json('gateway_response')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamp('notified_at')->nullable();       // the app confirmed it heard
            $t->unsignedSmallInteger('notify_attempts')->default(0);
            $t->timestamp('next_notify_at')->nullable();
            $t->string('notify_error', 190)->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
            $t->index(['app', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hub_payments');
    }
};
