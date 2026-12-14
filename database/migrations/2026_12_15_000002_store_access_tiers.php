<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E-book tiers, set per product by the admin: read online (off, free or a price) and download (off, free or a price),
 * plus what Familia Pro members get (nothing, read, or download). Orders remember which access was bought.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_products', function (Blueprint $t) {
            $t->unsignedInteger('read_price_tzs')->nullable()->after('price_tzs');   // null: no reading online
            $t->boolean('download_on')->default(true)->after('read_price_tzs');
            $t->string('pro_access', 10)->default('none')->after('download_on');      // none | read | download
        });
        DB::table('store_products')->where('in_pro', true)->update(['pro_access' => 'download']);
        Schema::table('store_products', fn (Blueprint $t) => $t->dropColumn('in_pro'));

        Schema::table('store_orders', function (Blueprint $t) {
            $t->string('access', 10)->nullable()->after('store_product_id');          // read | download (e-books)
        });
        Schema::table('store_downloads', function (Blueprint $t) {
            $t->string('kind', 10)->default('download')->after('store_product_id');  // download | read
        });
    }

    public function down(): void
    {
        Schema::table('store_downloads', fn (Blueprint $t) => $t->dropColumn('kind'));
        Schema::table('store_orders', fn (Blueprint $t) => $t->dropColumn('access'));
        Schema::table('store_products', fn (Blueprint $t) => $t->boolean('in_pro')->default(false));
        DB::table('store_products')->where('pro_access', '!=', 'none')->update(['in_pro' => true]);
        Schema::table('store_products', fn (Blueprint $t) => $t->dropColumn(['read_price_tzs', 'download_on', 'pro_access']));
    }
};
