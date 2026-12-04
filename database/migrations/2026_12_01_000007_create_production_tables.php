<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Production and Quality Check.
 * - machines: whether a machine is on the production floor and its ideal rate (pieces / hour).
 * - production_jobs: the production queue — one job per product of an approved sales order.
 * - production_entries: what a machine made in a shift on a date, with raw material and electricity used.
 * - quality_checks: approved / rejected pieces of each entry; product_type keeps each type of product separate.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->boolean('in_production')->default(false)->after('status');
            $table->decimal('ideal_rate', 10, 2)->nullable()->after('in_production'); // pieces per hour
        });

        Schema::create('production_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->foreignId('sales_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sales_order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('product_type', 20);
            $table->unsignedInteger('quantity');          // pieces to produce
            $table->string('status', 20)->default('queued'); // queued | in_production | completed | cancelled
            $table->dateTime('completed_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'product_type']);
        });

        Schema::create('production_entries', function (Blueprint $table) {
            $table->id();
            $table->date('produced_on');
            $table->foreignId('shift_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('machine_id')->constrained()->restrictOnDelete();
            $table->foreignId('production_job_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('product_type', 20);
            $table->unsignedInteger('quantity');          // pieces produced
            $table->decimal('hours', 5, 2);               // machine running hours
            $table->foreignId('raw_stock_item_id')->nullable()->constrained('stock_items')->nullOnDelete();
            $table->decimal('raw_kg', 12, 3)->default(0);
            $table->foreignId('stock_movement_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('electricity_kwh', 10, 2)->nullable();
            $table->string('qc_status', 20)->default('pending'); // pending | done
            $table->string('remarks', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['produced_on', 'shift_id']);
            $table->index(['qc_status', 'product_type']);
        });

        Schema::create('quality_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_entry_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('product_type', 20);
            $table->date('checked_on');
            $table->unsignedInteger('approved_qty');
            $table->unsignedInteger('rejected_qty');
            $table->string('reject_reason', 255)->nullable();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['product_type', 'checked_on']);
        });

        // Orders approved before Production existed join the queue for their manufactured products.
        $now = now();
        $n = 0;
        $rows = DB::table('sales_order_items')
            ->join('sales_orders', 'sales_orders.id', '=', 'sales_order_items.sales_order_id')
            ->join('products', 'products.id', '=', 'sales_order_items.product_id')
            ->where('sales_orders.status', 'approved')
            ->where('products.business_type', '!=', 'trading')
            ->orderBy('sales_order_items.id')
            ->get(['sales_order_items.id', 'sales_order_items.sales_order_id', 'sales_order_items.product_id', 'sales_order_items.quantity', 'products.product_type']);
        foreach ($rows as $r) {
            DB::table('production_jobs')->insert([
                'code' => 'PJ-'.str_pad((string) ++$n, 4, '0', STR_PAD_LEFT), 'sales_order_id' => $r->sales_order_id, 'sales_order_item_id' => $r->id,
                'product_id' => $r->product_id, 'product_type' => $r->product_type ?: 'other', 'quantity' => max(1, (int) $r->quantity),
                'status' => 'queued', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('quality_checks');
        Schema::dropIfExists('production_entries');
        Schema::dropIfExists('production_jobs');
        Schema::table('machines', function (Blueprint $table) {
            $table->dropColumn(['in_production', 'ideal_rate']);
        });
    }
};
