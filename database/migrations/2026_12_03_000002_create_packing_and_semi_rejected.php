<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quality Check → Packaging → finished stock.
 * - quality_checks: semi-rejected (reusable) pieces beside approved and rejected; packed_qty = approved pieces packed so far.
 *   Checks made before packaging existed already put their approved pieces into stock, so they count as packed.
 * - stock_items.reusable_product_id: the "Reusable – <product>" stock item semi-rejected pieces go into.
 * - packings: approved pieces packed, with the packing material used and where they are stored; finished stock goes up here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quality_checks', function (Blueprint $table) {
            $table->unsignedInteger('semi_rejected_qty')->default(0)->after('rejected_qty');
            $table->unsignedInteger('packed_qty')->default(0)->after('semi_rejected_qty');
        });
        DB::table('quality_checks')->update(['packed_qty' => DB::raw('approved_qty')]);

        Schema::table('stock_items', function (Blueprint $table) {
            $table->foreignId('reusable_product_id')->nullable()->unique()->after('product_id')->constrained('products')->nullOnDelete();
        });

        Schema::create('packings', function (Blueprint $table) {
            $table->id();
            $table->date('packed_on');
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('product_type', 20)->nullable();
            $table->unsignedInteger('quantity');                    // pieces packed
            $table->unsignedInteger('packs')->nullable();           // cartons / bags filled
            $table->unsignedInteger('pieces_per_pack')->nullable();
            $table->string('storage_place', 150);
            $table->foreignId('sales_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('stock_movement_id')->nullable()->constrained()->nullOnDelete();
            $table->string('remarks', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['packed_on', 'product_id']);
            $table->index('storage_place');
        });

        Schema::create('packing_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('packing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quality_check_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamps();
        });

        Schema::create('packing_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('packing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 12, 3);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('packing_materials');
        Schema::dropIfExists('packing_lots');
        Schema::dropIfExists('packings');
        Schema::table('stock_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reusable_product_id');
        });
        Schema::table('quality_checks', function (Blueprint $table) {
            $table->dropColumn(['semi_rejected_qty', 'packed_qty']);
        });
    }
};
