<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * POS bills are ordinary sale bills in Accounts, marked source = "pos". A bill paid at the counter has its
 * Money Received entry linked in pos_receipt_id; pos_payment says what was picked at the counter (paid / pending).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->string('source', 20)->nullable()->after('type');
            $table->string('pos_payment', 10)->nullable()->after('source');
            $table->foreignId('pos_receipt_id')->nullable()->after('pos_payment')->constrained('vouchers')->nullOnDelete();
            $table->index(['source', 'voucher_date']);
        });
    }

    public function down(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->dropIndex(['source', 'voucher_date']);
            $table->dropConstrainedForeignId('pos_receipt_id');
            $table->dropColumn(['source', 'pos_payment']);
        });
    }
};
