<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (!Schema::hasColumn('products', 'pack_sku')) {
                $table->string('pack_sku', 100)->nullable()->unique()->after('sku');
            }
            if (!Schema::hasColumn('products', 'pack_unit')) {
                $table->string('pack_unit', 50)->nullable()->after('unit');
            }
            if (!Schema::hasColumn('products', 'pack_size')) {
                $table->unsignedInteger('pack_size')->nullable()->after('pack_unit');
            }
            if (!Schema::hasColumn('products', 'pack_price')) {
                $table->unsignedInteger('pack_price')->nullable()->after('price');
            }
            if (!Schema::hasColumn('products', 'pack_cogs')) {
                $table->unsignedInteger('pack_cogs')->nullable()->after('cogs');
            }
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            foreach (['pack_cogs', 'pack_price', 'pack_size', 'pack_unit', 'pack_sku'] as $col) {
                if (Schema::hasColumn('products', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
