<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - production_entry_materials: the raw materials (any number) a machine used for a sheet row, each with its quantity.
 * - machine_stoppages: each time a machine is paused or put under maintenance, from the button click until it runs
 *   again. Paused / maintenance hours on the sheet are worked out from these.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_entry_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 12, 3);
            $table->timestamps();
        });

        Schema::create('machine_stoppages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('machine_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20); // paused | maintenance
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['machine_id', 'started_at']);
        });

        $now = now();
        DB::table('production_entries')->whereNotNull('raw_stock_item_id')->where('raw_kg', '>', 0)->orderBy('id')
            ->each(fn ($e) => DB::table('production_entry_materials')->insert([
                'production_entry_id' => $e->id, 'stock_item_id' => $e->raw_stock_item_id, 'quantity' => $e->raw_kg, 'created_at' => $now, 'updated_at' => $now,
            ]));

        // Machines stopped right now: their stoppage clock starts now.
        DB::table('machines')->whereIn('status', ['paused', 'maintenance'])->get(['id', 'status'])
            ->each(fn ($m) => DB::table('machine_stoppages')->insert([
                'machine_id' => $m->id, 'kind' => $m->status, 'started_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('machine_stoppages');
        Schema::dropIfExists('production_entry_materials');
    }
};
