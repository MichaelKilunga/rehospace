<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Familia ya RehoSpace: confirmed subscribers, messages to them, and one delivery row per person and channel. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscribers', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80)->nullable();
            $t->string('phone', 20)->unique();
            $t->string('email', 190)->nullable();
            $t->string('lang', 2)->default('sw');
            $t->json('topics');
            $t->boolean('sms_ok')->default(true);
            $t->boolean('email_ok')->default(false);
            $t->json('profile')->nullable();          // learners: level, interests, situation, mode, school
            $t->string('source', 16)->default('join'); // join | learner
            $t->string('ref', 16)->nullable();         // post code that brought them
            $t->string('ip_hash', 64)->nullable();
            $t->timestamp('confirmed_at')->nullable();
            $t->timestamp('unsubscribed_at')->nullable();
            $t->foreignId('member_user_id')->nullable(); // later: member sign-in
            $t->timestamps();
            $t->index(['confirmed_at', 'unsubscribed_at'], 'subscribers_active');
        });

        Schema::create('campaign_messages', function (Blueprint $t) {
            $t->id();
            $t->string('title', 120);
            $t->text('sms_text');
            $t->json('topics')->nullable();            // null = everyone
            $t->string('lang', 3)->default('all');     // all | sw | en
            $t->boolean('learners_only')->default(false);
            $t->string('status', 10)->default('draft'); // draft | sending | sent
            $t->unsignedInteger('recipients')->default(0);
            $t->unsignedInteger('sent_count')->default(0);
            $t->unsignedInteger('failed_count')->default(0);
            $t->unsignedInteger('skipped_count')->default(0);
            $t->foreignId('created_by')->nullable();
            $t->foreignId('sent_by')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
        });

        Schema::create('campaign_deliveries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('campaign_message_id')->constrained()->cascadeOnDelete();
            $t->foreignId('subscriber_id')->constrained()->cascadeOnDelete();
            $t->string('channel', 8)->default('sms');
            $t->string('status', 8)->default('pending'); // pending | sent | failed | skipped
            $t->string('error', 190)->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
            $t->unique(['campaign_message_id', 'subscriber_id', 'channel'], 'campaign_deliveries_once');
            $t->index(['status', 'id'], 'campaign_deliveries_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_deliveries');
        Schema::dropIfExists('campaign_messages');
        Schema::dropIfExists('subscribers');
    }
};
