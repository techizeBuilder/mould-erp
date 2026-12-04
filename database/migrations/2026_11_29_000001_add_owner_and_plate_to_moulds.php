<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mould master v4:
 * - who owns the mould: the company (VR Polymer), a client (customer) or a vendor it is rented from (creditor ledger);
 * - the plate fitted in it, with a history of plate changes (and the weight / cavities each plate gave).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('moulds', function (Blueprint $table) {
            $table->string('owner_type', 20)->default('company')->after('status');
            $table->foreignId('owner_customer_id')->nullable()->after('owner_type')->constrained('customers')->nullOnDelete();
            $table->foreignId('owner_ledger_id')->nullable()->after('owner_customer_id')->constrained('ledgers')->nullOnDelete();
            $table->string('plate_name', 100)->nullable()->after('cavities');
        });

        Schema::create('mould_plate_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mould_id')->constrained()->cascadeOnDelete();
            $table->string('old_plate', 100)->nullable();
            $table->string('new_plate', 100);
            $table->decimal('old_weight_grams', 10, 2)->nullable();
            $table->decimal('new_weight_grams', 10, 2)->nullable();
            $table->unsignedInteger('old_cavities')->nullable();
            $table->unsignedInteger('new_cavities')->nullable();
            $table->date('changed_on');
            $table->string('remarks', 1000)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mould_plate_changes');

        Schema::table('moulds', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_customer_id');
            $table->dropConstrainedForeignId('owner_ledger_id');
            $table->dropColumn(['owner_type', 'plate_name']);
        });
    }
};
