<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Hardware kits we sell with the software installed. Prices are for staff only.
        Schema::create('kits', function (Blueprint $t) {
            $t->id();
            $t->string('title_sw', 160);
            $t->string('title_en', 160);
            $t->text('body_sw')->nullable();           // one item per line
            $t->text('body_en')->nullable();
            $t->unsignedInteger('price_tzs')->default(0);
            $t->unsignedInteger('stock')->nullable();  // null = not counted
            $t->boolean('active')->default(false);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });
        // Company agents: one code for everything.
        Schema::create('hub_agents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('subscriber_id')->unique()->constrained('subscribers');
            $t->string('code', 12)->unique();
            $t->string('status', 10)->default('active');   // active | suspended
            $t->string('area', 80)->nullable();
            $t->string('note', 300)->nullable();
            $t->timestamps();
        });
        // Anything a client pays RehoSpace for by a personal link: kits, setup, support, projects.
        Schema::create('client_orders', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 10);                    // kit | setup | support | project
            $t->string('title', 160);
            $t->text('details')->nullable();
            $t->string('client_name', 120);
            $t->string('phone', 20);
            $t->string('lang', 2)->default('sw');
            $t->unsignedInteger('amount_tzs');
            $t->string('status', 10)->default('draft'); // draft | sent | paid | delivered | cancelled | refunded
            $t->string('pay_token', 32)->unique();
            $t->foreignId('kit_id')->nullable()->constrained('kits')->nullOnDelete();
            $t->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $t->foreignId('hub_agent_id')->nullable()->constrained('hub_agents')->nullOnDelete();
            $t->unsignedBigInteger('partner_id')->nullable()->index();
            $t->unsignedTinyInteger('renew_months')->nullable();   // support: ask again every N months
            $t->date('renews_on')->nullable();
            $t->unsignedBigInteger('renewed_by_id')->nullable();   // the next order, once made
            $t->string('note', 500)->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['status', 'renews_on'], 'client_orders_renew');
        });
        Schema::create('client_payments', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 24)->unique();     // RC...
            $t->foreignId('client_order_id')->constrained('client_orders');
            $t->unsignedInteger('amount_tzs');
            $t->string('phone', 20)->nullable();
            $t->string('status', 16)->default('pending');
            $t->string('gateway_reference', 80)->nullable()->index();
            $t->json('gateway_response')->nullable();
            $t->string('note', 200)->nullable();       // paid by hand: how
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at'], 'client_payments_status');
        });
        // What we owe agents and partners. The rate in force on the day is kept with the row.
        Schema::create('earnings', function (Blueprint $t) {
            $t->id();
            $t->string('person_type', 8);              // agent | partner
            $t->unsignedBigInteger('person_id');
            $t->foreignId('client_order_id')->constrained('client_orders');
            $t->unsignedInteger('base_tzs');
            $t->string('mode', 10);                    // flat | per_kind | share
            $t->decimal('percent', 5, 2);
            $t->unsignedInteger('amount_tzs');
            $t->string('status', 8)->default('owed');  // owed | paid | void
            $t->timestamp('paid_at')->nullable();
            $t->string('paid_note', 200)->nullable();
            $t->unsignedBigInteger('paid_by')->nullable();
            $t->timestamps();
            $t->unique(['person_type', 'person_id', 'client_order_id'], 'earnings_once');
            $t->index(['person_type', 'person_id', 'status'], 'earnings_person');
        });
        Schema::table('leads', function (Blueprint $t) {
            $t->unsignedBigInteger('hub_agent_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $t) {
            $t->dropIndex(['hub_agent_id']);
            $t->dropColumn('hub_agent_id');
        });
        foreach (['earnings', 'client_payments', 'client_orders', 'hub_agents', 'kits'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
