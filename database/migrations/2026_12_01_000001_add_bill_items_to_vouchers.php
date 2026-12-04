<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sale and purchase bills: what the bill is for (required), the sales order it bills, and its item lines
 * (a Product Master product or a free description, qty × rate). Existing bills get one line for their amount.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->string('bill_for', 30)->nullable()->after('type');
            $table->foreignId('sales_order_id')->nullable()->after('quotation_id')->constrained()->nullOnDelete();
        });

        Schema::create('voucher_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_id')->constrained()->cascadeOnDelete();
            // Snapshot of the product's serial and name, so a past bill always reads as it was made.
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_code', 50)->nullable();
            $table->string('description');
            $table->string('hsn_code', 20)->nullable();
            $table->decimal('quantity', 14, 3);
            $table->string('unit', 20)->default('pcs');
            $table->decimal('rate', 14, 3);
            $table->decimal('amount', 14, 2);
            $table->unsignedSmallInteger('sort')->default(0);
        });

        foreach (DB::table('vouchers')->whereIn('type', ['sales', 'purchase'])->get() as $bill) {
            DB::table('vouchers')->where('id', $bill->id)->update(['bill_for' => 'other']);
            $taxable = $bill->taxable_amount ?? $bill->amount;
            DB::table('voucher_items')->insert([
                'voucher_id' => $bill->id, 'description' => $bill->narration ?: 'As per bill', 'quantity' => 1, 'unit' => 'nos',
                'rate' => $taxable, 'amount' => $taxable, 'sort' => 0,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('voucher_items');
        Schema::table('vouchers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sales_order_id');
            $table->dropColumn('bill_for');
        });
    }
};
