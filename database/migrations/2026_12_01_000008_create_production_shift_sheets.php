<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shift-wise production sheets.
 * - production_shift_machines: which machines are on each shift's sheet (shift_id null = the single "Day" sheet
 *   used while no shifts are set up). Added once, they stay on the sheet every day.
 * - production_jobs.running: the orders currently running on the floor (picked at the top of the sheet).
 * - production_entries: running hours stay in `hours`; paused and maintenance hours are kept separately, and a
 *   row may record only downtime (no product).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_shift_machines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('machine_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['shift_id', 'machine_id']);
        });

        Schema::table('production_jobs', function (Blueprint $table) {
            $table->boolean('running')->default(false)->after('status');
        });

        Schema::table('production_entries', function (Blueprint $table) {
            $table->decimal('paused_hours', 5, 2)->default(0)->after('hours');
            $table->decimal('maintenance_hours', 5, 2)->default(0)->after('paused_hours');
            $table->foreignId('product_id')->nullable()->change();
            $table->string('product_type', 20)->nullable()->change();
        });

        // Machines already on the floor go on every active shift (or the Day sheet when there are no shifts).
        $machines = DB::table('machines')->where('in_production', true)->pluck('id');
        $shifts = DB::table('shifts')->where('is_active', true)->pluck('id');
        $now = now();
        foreach ($machines as $machineId) {
            foreach ($shifts->isEmpty() ? [null] : $shifts as $shiftId) {
                DB::table('production_shift_machines')->insert(['shift_id' => $shiftId, 'machine_id' => $machineId, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        // Orders already being made count as running.
        DB::table('production_jobs')->where('status', 'in_production')->update(['running' => true]);
    }

    public function down(): void
    {
        Schema::table('production_entries', function (Blueprint $table) {
            $table->dropColumn(['paused_hours', 'maintenance_hours']);
        });
        Schema::table('production_jobs', function (Blueprint $table) {
            $table->dropColumn('running');
        });
        Schema::dropIfExists('production_shift_machines');
    }
};
