<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['leads', 'customers'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('alt_phone', 20)->nullable()->after('phone');
            });
        }

        Schema::create('lead_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20);
            $table->string('name', 100);
            $table->string('phone', 20);
            $table->timestamps();
        });

        Schema::create('follow_up_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('follow_up_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 150)->nullable();
            $table->unsignedInteger('quantity')->nullable();
            $table->string('note')->nullable();
            $table->string('image_path')->nullable();
            $table->timestamps();
        });

        // Follow-ups that already name a product get it as their first line.
        DB::table('follow_up_items')->insertUsing(
            ['follow_up_id', 'product_id', 'created_at', 'updated_at'],
            DB::table('follow_ups')->whereIn('product_id', DB::table('products')->select('id'))->select('id', 'product_id', 'created_at', 'updated_at'),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_up_items');
        Schema::dropIfExists('lead_contacts');

        foreach (['leads', 'customers'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('alt_phone'));
        }
    }
};
