<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Owner switches for every module (blog, downloads, poster, follow-up SMS, tracking) and other settings.
        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('campaigns', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->timestamps();
        });

        // A blog article or a social post. Every post has a public page and a short share link /p/{code}.
        Schema::create('posts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 12);                 // article | social
            $t->string('code', 16)->unique();       // e.g. RP01; used by /p/{code} and /go/{code}
            $t->string('slug')->unique();
            $t->string('product', 20)->nullable();  // rehopos | pillpointone | pushsms | daycare | rehospace
            $t->string('lang', 2)->default('sw');
            $t->string('title');
            $t->string('summary', 300)->nullable();
            $t->longText('body')->nullable();       // Markdown
            $t->text('caption')->nullable();        // default social caption
            $t->string('cover')->nullable();        // public disk path of the main image
            $t->json('media')->nullable();          // [{path, kind: image|video, size: feed|pin|story, w, h}]
            $t->string('cta', 16)->default('whatsapp'); // download_rehopos | download_pillpointone | trial_daycare | pushsms | whatsapp | url
            $t->string('cta_url')->nullable();      // only when cta = url
            $t->string('status', 12)->default('draft'); // draft | scheduled | published
            $t->timestamp('publish_at')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'publish_at']);
        });

        // One row per platform a post goes to.
        Schema::create('post_targets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('post_id')->constrained()->cascadeOnDelete();
            $t->string('platform', 16);              // facebook | instagram | threads | linkedin | pinterest | tiktok | whatsapp
            $t->text('caption')->nullable();         // platform variant; falls back to post caption
            $t->string('status', 12)->default('pending'); // pending | manual | held | posting | posted | failed | skipped
            $t->string('remote_id')->nullable();
            $t->string('permalink')->nullable();
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->text('error')->nullable();
            $t->timestamp('next_try_at')->nullable();
            $t->timestamp('posted_at')->nullable();
            $t->timestamps();
            $t->unique(['post_id', 'platform']);
            $t->index(['status', 'next_try_at']);
        });

        Schema::create('platform_accounts', function (Blueprint $t) {
            $t->id();
            $t->string('platform', 16)->unique();
            $t->string('name')->nullable();          // page / profile / board name
            $t->string('remote_id')->nullable();     // page id, IG user id, board id, person URN...
            $t->text('token')->nullable();           // encrypted cast
            $t->text('refresh_token')->nullable();   // encrypted cast
            $t->timestamp('token_expires_at')->nullable();
            $t->json('extra')->nullable();
            $t->boolean('enabled')->default(false);  // off = its targets go to the manual queue
            $t->timestamps();
        });

        // Clicks on /go/{code} and share links.
        Schema::create('clicks', function (Blueprint $t) {
            $t->id();
            $t->string('code', 16)->index();
            $t->string('platform', 16)->nullable();
            $t->string('target', 24)->nullable();
            $t->char('ip_hash', 64)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
        });

        // Installer releases (files live on Cloudflare R2).
        Schema::create('releases', function (Blueprint $t) {
            $t->id();
            $t->string('product', 20);               // rehopos | pillpointone
            $t->string('version', 20);
            $t->string('file_key');                  // R2 object key
            $t->string('file_name');
            $t->unsignedBigInteger('size')->default(0);
            $t->char('sha256', 64);
            $t->text('notes')->nullable();
            $t->boolean('current')->default(false);
            $t->timestamps();
            $t->unique(['product', 'version']);
        });

        // Someone who asked for a download. The code links the download to the app's registration.
        Schema::create('downloads', function (Blueprint $t) {
            $t->id();
            $t->string('code', 8)->unique();         // shown and sent by SMS; typed in the app (optional)
            $t->foreignId('release_id')->nullable()->constrained()->nullOnDelete();
            $t->string('product', 20);
            $t->string('business_name');
            $t->string('phone', 15)->index();        // 255XXXXXXXXX
            $t->string('ref', 16)->nullable()->index(); // campaign code
            $t->string('platform', 16)->nullable();
            $t->char('ip_hash', 64)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->unsignedInteger('fetches')->default(0);
            $t->timestamp('sms_sent_at')->nullable();
            $t->timestamps();
        });

        // Contact form, WhatsApp-intent and other leads.
        Schema::create('leads', function (Blueprint $t) {
            $t->id();
            $t->string('source', 16);                // contact | download | install | purchase
            $t->string('name')->nullable();
            $t->string('business')->nullable();
            $t->string('phone', 15)->nullable()->index();
            $t->string('product', 30)->nullable();
            $t->text('message')->nullable();
            $t->string('ref', 16)->nullable()->index();
            $t->string('status', 12)->default('new'); // new | contacted | won | lost
            $t->timestamps();
        });

        // Events from the licence servers (rehopos.com, pillpointone.com).
        Schema::create('install_events', function (Blueprint $t) {
            $t->id();
            $t->string('event', 24);                 // install_registered | licence_bought
            $t->string('product', 20);
            $t->char('machine_hash', 64);
            $t->string('business_name')->nullable();
            $t->string('phone', 15)->nullable()->index();
            $t->string('ref', 16)->nullable()->index();
            $t->string('download_code', 8)->nullable()->index();
            $t->foreignId('download_id')->nullable()->constrained()->nullOnDelete();
            $t->string('offer', 16)->nullable();
            $t->unsignedBigInteger('amount_tzs')->nullable();
            $t->timestamp('happened_at');
            $t->timestamps();
            $t->unique(['event', 'machine_hash', 'happened_at']);
        });

        // Follow-up SMS to people who downloaded (owner switch, off by default).
        Schema::create('followups', function (Blueprint $t) {
            $t->id();
            $t->foreignId('download_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('day');          // 1 | 5 | 8
            $t->string('status', 12)->default('pending'); // pending | sent | skipped | failed
            $t->timestamp('due_at')->index();
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
            $t->unique(['download_id', 'day']);
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable();
            $t->string('action', 60);
            $t->string('subject')->nullable();
            $t->json('data')->nullable();
            $t->char('ip_hash', 64)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'followups', 'install_events', 'leads', 'downloads', 'releases', 'clicks',
            'platform_accounts', 'post_targets', 'posts', 'campaigns', 'settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
