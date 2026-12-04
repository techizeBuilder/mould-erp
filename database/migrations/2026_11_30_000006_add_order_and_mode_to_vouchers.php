<?php

use App\Models\Ledger;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Money received against an order: a receipt can point at the won quotation (the order) it was paid for,
 * and records how it was paid. Also makes sure there is a bank account to receive non-cash payments into.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->foreignId('quotation_id')->nullable()->after('counter_ledger_id')->constrained()->nullOnDelete();
            $table->string('payment_mode', 20)->nullable()->after('quotation_id');
        });

        if (! Ledger::where('ledger_group', 'bank')->exists()) {
            Ledger::create([
                'name' => 'Bank Account', 'ledger_group' => 'bank', 'opening_balance' => 0, 'opening_type' => 'dr', 'status' => 'active',
                'remarks' => 'Rename this to your bank (e.g. HDFC Current A/c) and add the account number.',
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('quotation_id');
            $table->dropColumn('payment_mode');
        });
    }
};
