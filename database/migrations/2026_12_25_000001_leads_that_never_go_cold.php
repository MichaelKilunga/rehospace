<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $t) {
            $t->char('country', 2)->nullable()->index();             // from the phone number: TZ, KE, UG...
            $t->string('lang', 2)->default('sw');
            $t->timestamp('call_by')->nullable()->index();
            $t->timestamp('contacted_at')->nullable();
            $t->timestamp('reminded_at')->nullable();                // the owner was told nobody called
            $t->timestamp('followup_at')->nullable()->index();       // the next follow-up SMS; null = none
            $t->unsignedTinyInteger('followups_sent')->default(0);
        });
        Schema::table('hub_agents', function (Blueprint $t) {
            $t->string('kind', 10)->default('agent');                // agent | customer (shares their own link)
        });
        Schema::table('subscribers', function (Blueprint $t) {
            $t->timestamp('email_bounced_at')->nullable();
        });
        // Numbers that pressed "stop" in a follow-up SMS.
        Schema::create('sms_stops', function (Blueprint $t) {
            $t->string('phone', 15)->primary();
            $t->timestamp('created_at')->useCurrent();
        });
        // How many times a page was opened on a day. Nothing about who opened it.
        Schema::create('daily_visits', function (Blueprint $t) {
            $t->id();
            $t->date('day');
            $t->string('page', 100);
            $t->unsignedInteger('n')->default(0);
            $t->unique(['day', 'page'], 'daily_visits_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_visits');
        Schema::dropIfExists('sms_stops');
        Schema::table('subscribers', fn (Blueprint $t) => $t->dropColumn('email_bounced_at'));
        Schema::table('hub_agents', fn (Blueprint $t) => $t->dropColumn('kind'));
        Schema::table('leads', function (Blueprint $t) {
            $t->dropIndex(['country']);
            $t->dropIndex(['call_by']);
            $t->dropIndex(['followup_at']);
            $t->dropColumn(['country', 'lang', 'call_by', 'contacted_at', 'reminded_at', 'followup_at', 'followups_sent']);
        });
    }
};
