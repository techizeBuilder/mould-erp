<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Products take their height from the mould, like volume and shape. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('height_mm', 8, 2)->nullable()->after('capacity_ml');
        });

        foreach (DB::table('moulds')->whereNotNull('height_mm')->get(['id', 'height_mm']) as $mould) {
            DB::table('products')->where('mould_id', $mould->id)->update(['height_mm' => $mould->height_mm]);
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('height_mm');
        });
    }
};
