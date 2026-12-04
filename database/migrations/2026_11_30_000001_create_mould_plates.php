<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plates become a selectable list: each plate records the weight and cavities it gives.
 * A mould without a plate runs on its default plate. Typed plate names move into the list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mould_plates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('mould_type', 20)->nullable();
            $table->decimal('weight_grams', 10, 2)->nullable();
            $table->unsignedInteger('cavities')->nullable();
            $table->timestamps();
        });

        Schema::table('moulds', function (Blueprint $table) {
            $table->foreignId('plate_id')->nullable()->after('cavities')->constrained('mould_plates')->nullOnDelete();
        });

        $now = now();
        foreach (DB::table('moulds')->whereNotNull('plate_name')->orderBy('id')->get() as $mould) {
            $plateId = DB::table('mould_plates')->where('name', $mould->plate_name)->value('id')
                ?? DB::table('mould_plates')->insertGetId([
                    'name' => $mould->plate_name, 'mould_type' => $mould->mould_type, 'weight_grams' => $mould->weight_grams,
                    'cavities' => $mould->cavities, 'created_at' => $now, 'updated_at' => $now,
                ]);
            DB::table('moulds')->where('id', $mould->id)->update(['plate_id' => $plateId]);
        }

        Schema::table('moulds', function (Blueprint $table) {
            $table->dropColumn('plate_name');
        });

        // Going back to the default plate is a change too.
        Schema::table('mould_plate_changes', function (Blueprint $table) {
            $table->string('new_plate', 100)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('moulds', function (Blueprint $table) {
            $table->string('plate_name', 100)->nullable()->after('cavities');
        });
        foreach (DB::table('moulds')->whereNotNull('plate_id')->get(['id', 'plate_id']) as $mould) {
            DB::table('moulds')->where('id', $mould->id)->update(['plate_name' => DB::table('mould_plates')->where('id', $mould->plate_id)->value('name')]);
        }
        Schema::table('moulds', function (Blueprint $table) {
            $table->dropConstrainedForeignId('plate_id');
        });
        Schema::dropIfExists('mould_plates');
    }
};
