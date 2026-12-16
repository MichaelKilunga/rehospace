<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Facebook videos were saved as "/reel/123/", so "View" opened our own site instead of Facebook. */
    public function up(): void
    {
        foreach (DB::table('post_targets')->where('platform', 'facebook')->where('permalink', 'like', '/%')->get(['id', 'permalink']) as $t) {
            DB::table('post_targets')->where('id', $t->id)->update(['permalink' => 'https://www.facebook.com'.$t->permalink]);
        }
    }

    public function down(): void {}
};
