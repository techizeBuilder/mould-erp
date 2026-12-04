<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An employee's ERP login, so work assigned to the employee (such as collecting a payment with a
 * customer's OTP) shows up when they sign in. Existing logins are matched by email where it's unambiguous.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->unique()->after('code')->constrained()->nullOnDelete();
        });

        $users = \Illuminate\Support\Facades\DB::table('users')->whereNotNull('email')->pluck('id', 'email')->mapWithKeys(fn ($id, $email) => [strtolower($email) => $id]);
        $taken = [];
        foreach (\Illuminate\Support\Facades\DB::table('employees')->whereNotNull('email')->orderBy('id')->get(['id', 'email']) as $employee) {
            $userId = $users[strtolower($employee->email)] ?? null;
            if ($userId && ! isset($taken[$userId])) {
                $taken[$userId] = true;
                \Illuminate\Support\Facades\DB::table('employees')->where('id', $employee->id)->update(['user_id' => $userId]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
