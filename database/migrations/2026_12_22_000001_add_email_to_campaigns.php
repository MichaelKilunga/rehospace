<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Familia messages by email: an email is used only after its owner presses the link we send to it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscribers', function (Blueprint $t) {
            $t->timestamp('email_confirm_sent_at')->nullable(); // null with an unconfirmed email = the link still has to go out
            $t->timestamp('email_confirmed_at')->nullable();
            $t->index('email', 'subscribers_email');
        });
        Schema::table('campaign_messages', function (Blueprint $t) {
            $t->text('sms_text')->nullable()->change();
            $t->string('email_subject', 150)->nullable();
            $t->text('email_body')->nullable();               // Markdown
            $t->unsignedInteger('sms_people')->default(0);
            $t->unsignedInteger('email_people')->default(0);
        });
        DB::table('campaign_messages')->update(['sms_people' => DB::raw('recipients')]);
    }

    public function down(): void
    {
        Schema::table('campaign_messages', fn (Blueprint $t) => $t->dropColumn(['email_subject', 'email_body', 'sms_people', 'email_people']));
        Schema::table('subscribers', function (Blueprint $t) {
            $t->dropIndex('subscribers_email');
            $t->dropColumn(['email_confirm_sent_at', 'email_confirmed_at']);
        });
    }
};
