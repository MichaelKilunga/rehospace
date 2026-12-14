<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Staff accounts: roles with a level per admin area, invites, and per-person sign-in settings. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60)->unique();
            $t->string('description', 200)->nullable();
            $t->json('permissions');                 // {"today":"edit","posts":"view",...}
            $t->boolean('require_totp')->default(false);
            $t->timestamps();
        });

        Schema::table('users', function (Blueprint $t) {
            $t->string('phone', 20)->nullable()->unique()->after('email');
            $t->foreignId('role_id')->nullable()->after('phone')->constrained('roles')->nullOnDelete();
            $t->boolean('active')->default(true)->after('role_id');
            $t->text('totp_secret')->nullable();       // encrypted
            $t->text('totp_recovery')->nullable();     // JSON of hashes
            $t->unsignedBigInteger('totp_last_step')->default(0);
            $t->unsignedInteger('session_epoch')->default(0);
            $t->boolean('sms_hand_posting')->default(false);
            $t->timestamp('last_login_at')->nullable();
        });

        Schema::create('staff_invites', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('token_hash', 64)->unique();
            $t->timestamp('expires_at');
            $t->timestamp('used_at')->nullable();
            $t->timestamps();
        });

        $now = now();
        DB::table('roles')->insert([
            ['name' => 'Manager', 'description' => 'Runs the daily work: posts, hand-posting, leads and the website.',
                'permissions' => json_encode(['today' => 'edit', 'posts' => 'edit', 'leads' => 'edit', 'stats' => 'view', 'website' => 'edit', 'audit' => 'view', 'server' => 'none']),
                'require_totp' => false, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Posting assistant', 'description' => 'Posts by hand on the platforms with no automatic posting.',
                'permissions' => json_encode(['today' => 'edit', 'posts' => 'view', 'leads' => 'none', 'stats' => 'none', 'website' => 'none', 'audit' => 'none', 'server' => 'none']),
                'require_totp' => false, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Viewer', 'description' => 'Can look, cannot change anything.',
                'permissions' => json_encode(['today' => 'none', 'posts' => 'view', 'leads' => 'view', 'stats' => 'view', 'website' => 'none', 'audit' => 'none', 'server' => 'none']),
                'require_totp' => false, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_invites');
        Schema::table('users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('role_id');
            $t->dropUnique(['phone']);
            $t->dropColumn(['phone', 'active', 'totp_secret', 'totp_recovery', 'totp_last_step', 'session_epoch', 'sms_hand_posting', 'last_login_at']);
        });
        Schema::dropIfExists('roles');
    }
};
