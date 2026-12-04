<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cash / UPI collection by an employee: the customer is mailed a one-time code and the name of the
 * employee coming to collect. The employee enters the code the customer reads out, which proves to both
 * sides that this is the right person, and the receipt is then recorded against it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collection_otps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bill_id')->constrained('vouchers')->cascadeOnDelete();
            $table->foreignId('ledger_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('email');
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('expires_at');
            $table->dateTime('verified_at')->nullable();
            $table->foreignId('receipt_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_otps');
    }
};
