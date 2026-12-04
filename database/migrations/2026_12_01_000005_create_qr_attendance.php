<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Self-service attendance: an employee signs in on their phone with mobile number + 4-digit PIN and scans the
 * QR code put up at the gate. Every scan, accepted or not, is logged with the reason, for HR to look into.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('pin_hash')->nullable()->after('phone');
            $table->dateTime('pin_set_at')->nullable()->after('pin_hash');
        });

        Schema::table('attendances', function (Blueprint $table) {
            // How it was marked: by HR on the attendance sheet, or by the employee scanning the QR code.
            $table->string('source', 10)->default('manual')->after('remarks');
        });

        Schema::create('attendance_qr_codes', function (Blueprint $table) {
            $table->id();
            $table->string('token', 64)->unique();
            $table->string('label', 100)->default('Main gate');
            $table->dateTime('revoked_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('attendance_scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('qr_code_id')->nullable()->constrained('attendance_qr_codes')->nullOnDelete();
            $table->dateTime('scanned_at');
            $table->string('result', 10);                  // in | out | rejected
            $table->string('reason', 40)->nullable();      // why a scan was rejected
            $table->string('message', 500);                // what the employee was shown
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->index(['employee_id', 'scanned_at']);
            $table->index('scanned_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_scans');
        Schema::dropIfExists('attendance_qr_codes');
        Schema::table('attendances', fn (Blueprint $table) => $table->dropColumn('source'));
        Schema::table('employees', fn (Blueprint $table) => $table->dropColumn(['pin_hash', 'pin_set_at']));
    }
};
