<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Programmes: IPT / field attachment, internships and short courses. People apply on a RehoForms form (PushSMS);
 * each registration reaches the hub by a signed webhook. Staff accept or decline; accepted people pay by a personal
 * link (Snippe, RehoSpace's own account); paying admits them and takes a seat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programmes', function (Blueprint $t) {
            $t->id();
            $t->string('type', 12);                       // ipt | internship | course
            $t->string('slug', 80)->unique();
            $t->string('title_sw', 160);
            $t->string('title_en', 160);
            $t->string('summary_sw', 300)->nullable();
            $t->string('summary_en', 300)->nullable();
            $t->text('body_sw')->nullable();
            $t->text('body_en')->nullable();
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->date('apply_by')->nullable();
            $t->unsignedSmallInteger('seats')->nullable();
            $t->unsignedInteger('fee_tzs')->default(0);
            $t->string('mode', 12)->default('morogoro');   // morogoro | online | both
            $t->string('form_url', 190)->nullable();        // https://pushsms.../f/abc123
            $t->string('form_slug', 16)->nullable()->unique();
            $t->unsignedTinyInteger('pay_days')->default(7);
            $t->text('joining_sw')->nullable();             // SMS after paying: start date, what to bring
            $t->text('joining_en')->nullable();
            $t->string('status', 10)->default('draft');     // draft | open | closed
            $t->timestamps();
        });

        Schema::create('programme_applications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('programme_id')->constrained('programmes');
            $t->string('form_reference', 20);
            $t->foreignId('subscriber_id')->nullable()->constrained('subscribers')->nullOnDelete();
            $t->string('name', 190)->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('email', 190)->nullable();
            $t->json('answers')->nullable();                // [{label, value}]
            $t->string('lang', 2)->default('sw');
            $t->string('status', 12)->default('pending');   // pending | accepted | declined | admitted | released | withdrawn
            $t->string('note', 300)->nullable();            // staff note / decline reason
            $t->unsignedInteger('fee_tzs')->nullable();     // set when accepted (can differ per person)
            $t->string('pay_token', 40)->nullable()->unique();
            $t->timestamp('accepted_at')->nullable();
            $t->timestamp('pay_until')->nullable();
            $t->timestamp('reminded_at')->nullable();
            $t->timestamp('admitted_at')->nullable();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['programme_id', 'form_reference'], 'prog_apps_once');
            $t->index(['programme_id', 'status'], 'prog_apps_status');
        });

        Schema::create('programme_payments', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 24)->unique();
            $t->foreignId('programme_application_id')->constrained('programme_applications');
            $t->unsignedInteger('amount_tzs');
            $t->string('phone', 20);
            $t->string('status', 16)->default('pending');
            $t->string('gateway_reference', 80)->nullable();
            $t->json('gateway_response')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->string('note', 200)->nullable();            // e.g. "cash at the office", recorded by staff
            $t->timestamps();
            $t->index(['status', 'created_at'], 'prog_pay_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('programme_payments');
        Schema::dropIfExists('programme_applications');
        Schema::dropIfExists('programmes');
    }
};
