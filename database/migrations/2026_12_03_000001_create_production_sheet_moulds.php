<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - production_sheet_moulds: the moulds a machine used in a shift on a date (any number), entered on the
 *   production sheet. Kept apart from production_entries because a machine can make several products in a shift.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_sheet_moulds', function (Blueprint $table) {
            $table->id();
            $table->date('produced_on');
            $table->foreignId('shift_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('machine_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mould_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['produced_on', 'shift_id', 'machine_id']);
            $table->index(['machine_id', 'produced_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_sheet_moulds');
    }
};
