<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dispatch details of a POS bill and its gate pass: how the goods leave (vehicle, driver, transporter), and when
 * the gate let them out.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dispatches', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();                 // gate pass number, GP-0001
            $table->foreignId('voucher_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('sales_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('mode', 20);                           // customer_vehicle | own_vehicle | transporter | courier | hand
            $table->string('vehicle_number', 20)->nullable();
            $table->string('driver_name', 100)->nullable();
            $table->string('driver_phone', 20)->nullable();
            $table->string('transporter_name', 150)->nullable();
            $table->string('lr_number', 60)->nullable();           // lorry receipt / docket no.
            $table->string('eway_bill_number', 20)->nullable();
            $table->unsignedInteger('packages')->nullable();       // cartons / bags going out
            $table->string('ship_to', 1000)->nullable();
            $table->string('note', 300)->nullable();
            $table->string('status', 20)->default('ready');        // ready | exited | cancelled
            $table->dateTime('exited_at')->nullable();
            $table->foreignId('exited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('exit_note', 300)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index('vehicle_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dispatches');
    }
};
