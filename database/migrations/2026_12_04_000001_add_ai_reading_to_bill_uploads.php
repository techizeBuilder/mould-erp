<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bill photos are read by AI after upload: what it found, and whether it worked. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bill_uploads', function (Blueprint $table) {
            $table->string('ai_status', 20)->nullable()->after('status'); // reading | done | failed | off
            $table->json('ai_data')->nullable()->after('ai_status');
            $table->string('ai_error', 500)->nullable()->after('ai_data');
            $table->dateTime('ai_read_at')->nullable()->after('ai_error');
        });
    }

    public function down(): void
    {
        Schema::table('bill_uploads', function (Blueprint $table) {
            $table->dropColumn(['ai_status', 'ai_data', 'ai_error', 'ai_read_at']);
        });
    }
};
