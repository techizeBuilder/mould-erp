<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Credit notes, debit notes, purchase orders and delivery notes, printed in the company's own format,
 * and the extra printed details (e-way bill, IRN, vehicle, terms…) of tax invoices and sales orders.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_documents', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->string('number', 40);
            $table->string('title', 60);
            $table->date('doc_date');
            $table->foreignId('party_ledger_id')->constrained('ledgers')->restrictOnDelete();
            // The party as it was when the document was saved, so a past document always reads as it was made.
            $table->json('party');
            $table->json('details')->nullable();
            $table->boolean('is_interstate')->default(false);
            $table->decimal('taxable_amount', 14, 2)->default(0);
            $table->decimal('tax_amount', 14, 2)->default(0);
            $table->decimal('round_off', 6, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            // A credit / debit note's entry in the books.
            $table->foreignId('voucher_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['type', 'number']);
            $table->index(['type', 'doc_date']);
        });

        Schema::create('trade_document_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trade_document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->string('detail', 500)->nullable();
            $table->string('hsn_code', 20)->nullable();
            $table->date('due_on')->nullable();
            // A note can be for an amount alone (a rate difference), with no quantity.
            $table->decimal('quantity', 14, 3)->nullable();
            $table->string('unit', 20)->default('pcs');
            $table->decimal('rate', 14, 3)->nullable();
            $table->decimal('amount', 14, 2);
            $table->decimal('gst_rate', 5, 2)->default(18);
            $table->unsignedSmallInteger('sort')->default(0);
        });

        Schema::table('vouchers', function (Blueprint $table) {
            $table->json('print_details')->nullable();
            $table->decimal('round_off', 6, 2)->default(0);
        });
        Schema::table('voucher_items', fn (Blueprint $table) => $table->string('detail', 500)->nullable());
        Schema::table('sales_orders', fn (Blueprint $table) => $table->json('print_details')->nullable());
        Schema::table('sales_order_items', fn (Blueprint $table) => $table->string('detail', 500)->nullable());
    }

    public function down(): void
    {
        Schema::table('sales_order_items', fn (Blueprint $table) => $table->dropColumn('detail'));
        Schema::table('sales_orders', fn (Blueprint $table) => $table->dropColumn('print_details'));
        Schema::table('voucher_items', fn (Blueprint $table) => $table->dropColumn('detail'));
        Schema::table('vouchers', fn (Blueprint $table) => $table->dropColumn(['print_details', 'round_off']));
        Schema::dropIfExists('trade_document_items');
        Schema::dropIfExists('trade_documents');
    }
};
