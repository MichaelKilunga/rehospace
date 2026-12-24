<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RehoSpace Workspace (phase 2W): social accounts a customer connects (TikTok first) and the posts
 * the workspace publishes for them. Tokens are stored encrypted by the model.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 20);              // tiktok (facebook, instagram, google... later)
            $table->string('remote_id', 120);            // TikTok open_id
            $table->string('name')->nullable();
            $table->text('token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->json('extra')->nullable();           // avatar, scope, mode, refresh_expires_at
            $table->boolean('enabled')->default(true);
            $table->timestamps();
            $table->unique(['platform', 'remote_id']);
            $table->index(['customer_id', 'platform']);
        });

        Schema::create('workspace_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workspace_account_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 20);
            $table->text('caption')->nullable();
            $table->string('media_path')->nullable();    // private storage, removed some days after posting
            $table->string('media_mime', 60)->nullable();
            $table->unsignedBigInteger('media_size')->nullable();
            $table->json('settings')->nullable();        // TikTok post_info chosen by the customer
            $table->timestamp('confirmed_at')->nullable(); // when the customer agreed to the platform's declarations
            $table->timestamp('publish_at');
            $table->string('status', 16)->default('scheduled'); // scheduled|posting|processing|posted|failed|cancelled
            $table->string('remote_id', 120)->nullable(); // TikTok publish_id
            $table->text('error')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('next_check_at')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'publish_at']);
            $table->index(['customer_id', 'publish_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_posts');
        Schema::dropIfExists('workspace_accounts');
    }
};
