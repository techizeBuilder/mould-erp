<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inventory and Purchase.
 * - stock_items: raw materials (one per resin, matched to a product's material), finished goods (one per product),
 *   packing and consumables, each with on-hand quantity and a reorder level.
 * - stock_movements: every change in stock, signed, with the balance after it.
 * - purchase_requests: what has to be bought — raised when stock runs low or a sales order needs more raw material.
 * - sales_order_materials: the raw material each sales order needs, so later orders know what is already spoken for.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('kind', 20);                 // raw_material | finished | packing | consumable
            $table->string('material', 20)->nullable(); // raw materials: PET, HDPE, PP… (Product Master's material)
            $table->foreignId('product_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('unit', 20)->default('kg');
            $table->decimal('quantity', 14, 3)->default(0);
            $table->decimal('reorder_level', 14, 3)->default(0);
            $table->decimal('reorder_qty', 14, 3)->default(0);
            $table->string('status', 20)->default('active');
            $table->string('remarks', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['kind', 'material']);
        });

        Schema::create('purchase_requests', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->foreignId('stock_item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->string('reason', 20);               // low_stock | sales_order | manual
            $table->foreignId('sales_order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('open'); // open | ordered | received | cancelled
            $table->foreignId('supplier_ledger_id')->nullable()->constrained('ledgers')->nullOnDelete();
            $table->decimal('rate', 14, 3)->nullable();
            $table->date('expected_on')->nullable();
            $table->dateTime('ordered_at')->nullable();
            $table->decimal('received_qty', 14, 3)->default(0);
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'stock_item_id']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_item_id')->constrained()->cascadeOnDelete();
            $table->date('moved_on');
            $table->string('type', 20);                 // opening | purchase_in | production_in | issue | dispatch | adjust
            $table->decimal('quantity', 14, 3);         // + in, − out
            $table->decimal('balance_after', 14, 3);
            $table->foreignId('sales_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('purchase_request_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 60)->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['stock_item_id', 'moved_on']);
            $table->index('sales_order_id');
        });

        Schema::create('sales_order_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_item_id')->constrained()->cascadeOnDelete();
            $table->decimal('required_qty', 14, 3);
            $table->unique(['sales_order_id', 'stock_item_id']);
        });

        // A raw material for each resin products are made of, and a finished-goods item for each product.
        $now = now();
        $n = 0;
        $code = function () use (&$n) {
            return 'STK-'.str_pad((string) ++$n, 4, '0', STR_PAD_LEFT);
        };
        foreach (['PET' => 'PET Resin', 'HDPE' => 'HDPE Granules', 'PP' => 'PP Granules'] as $material => $name) {
            DB::table('stock_items')->insert(['code' => $code(), 'name' => $name, 'kind' => 'raw_material', 'material' => $material, 'unit' => 'kg', 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach (DB::table('products')->orderBy('id')->get(['id', 'name', 'unit', 'status']) as $p) {
            DB::table('stock_items')->insert([
                'code' => $code(), 'name' => $p->name ?: "Product #{$p->id}", 'kind' => 'finished', 'product_id' => $p->id,
                'unit' => $p->unit ?: 'pcs', 'status' => $p->status === 'inactive' ? 'inactive' : 'active', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // The placeholder modules become real screens: whoever had rights keeps them.
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_order_materials');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('purchase_requests');
        Schema::dropIfExists('stock_items');
    }
};
