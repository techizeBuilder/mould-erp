<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\AttendanceQrCode;
use App\Models\AttendanceScan;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** HR's QR attendance page: the code to print and put up at the gate, who can use it, and every scan. */
class AttendanceQrController extends Controller
{
    public function show(Request $request)
    {
        $date = Carbon::parse($request->input('date', today()->toDateString()));

        return view('hr.attendance.qr', [
            'qr' => AttendanceQrCode::current() ?? AttendanceQrCode::issue($request->user()),
            'date' => $date,
            'scans' => AttendanceScan::with('employee:id,code,name')->whereDate('scanned_at', $date)->latest('scanned_at')->limit(300)->get(),
            'withPin' => Employee::where('status', 'active')->whereNotNull('pin_hash')->count(),
            'withoutPin' => Employee::where('status', 'active')->whereNull('pin_hash')->orderBy('name')->get(['id', 'code', 'name', 'phone']),
        ]);
    }

    public function regenerate(Request $request)
    {
        AttendanceQrCode::issue($request->user());

        return redirect()->route('hr.attendance.qr')->with('success', 'New QR code made. The old one has stopped working — print this one and replace it at the gate.');
    }
}
