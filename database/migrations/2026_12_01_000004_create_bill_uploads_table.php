<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bill photos uploaded at the gate: a supplier's bill (to pay) or a copy of our own sale bill (to receive),
 * with when and by whom it was uploaded. Accounts reviews each one and enters it in the books.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bill_uploads', function (Blueprint $table) {
            $table->id();
            $table->string('direction', 20);               // payable | receivable
            $table->string('file_path');
            $table->string('original_name')->nullable();
            $table->string('mime', 100)->nullable();
            $table->dateTime('uploaded_at');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            // What the gateman could read off the bill (optional), corrected by accounts on review.
            $table->string('party_name')->nullable();
            $table->foreignId('ledger_id')->nullable()->constrained()->nullOnDelete();
            $table->string('bill_number', 60)->nullable();
            $table->date('bill_date')->nullable();
            $table->decimal('amount', 14, 2)->nullable();
            $table->string('note', 500)->nullable();
            $table->string('status', 20)->default('new');
            $table->string('review_note', 500)->nullable();
            $table->foreignId('voucher_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['direction', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_uploads');
    }
};
