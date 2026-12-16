<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Payments made inside our own systems by customers an agent brought, reported by each system. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_sales', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hub_agent_id')->constrained('hub_agents');
            $t->string('product', 16);                  // pillpointone | rehopos | daycare | pushsms
            $t->string('reference', 100);               // the payment in that system
            $t->string('customer_ref', 80);             // the customer in that system
            $t->string('customer_name', 160)->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('what', 120)->nullable();
            $t->unsignedInteger('amount_tzs');
            $t->string('no_earning', 20)->nullable();   // why nothing was earned: paused | own | limit | no_rate
            $t->timestamp('happened_at')->nullable();
            $t->timestamp('reversed_at')->nullable();
            $t->timestamps();
            $t->unique(['product', 'reference'], 'agent_sales_once');
            $t->index(['hub_agent_id', 'product', 'customer_ref'], 'agent_sales_customer');
        });
        Schema::table('earnings', function (Blueprint $t) {
            $t->unsignedBigInteger('client_order_id')->nullable()->change();
            $t->foreignId('agent_sale_id')->nullable()->constrained('agent_sales');
            $t->unique('agent_sale_id', 'earnings_sale_once');
        });
        Schema::table('downloads', function (Blueprint $t) {
            $t->unsignedBigInteger('hub_agent_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('downloads', function (Blueprint $t) {
            $t->dropIndex(['hub_agent_id']);
            $t->dropColumn('hub_agent_id');
        });
        Schema::table('earnings', function (Blueprint $t) {
            $t->dropForeign(['agent_sale_id']);
            $t->dropUnique('earnings_sale_once');
            $t->dropColumn('agent_sale_id');
        });
        Schema::dropIfExists('agent_sales');
    }
};
