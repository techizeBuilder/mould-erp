<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureStaffSignedIn;
use App\Models\Attendance;
use App\Models\AttendanceQrCode;
use App\Models\AttendanceScan;
use App\Models\Employee;
use App\Support\QrAttendance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * The employee's attendance app, in Hindi: sign in with mobile number + 4-digit PIN, then scan the gate QR code.
 * Scanning with the phone camera opens the QR's link, which marks attendance straight away.
 */
class StaffController extends Controller
{
    public function showLogin(Request $request)
    {
        if ($request->session()->get(EnsureStaffSignedIn::SESSION_KEY)) {
            return redirect()->route('staff.home');
        }

        return view('staff.login', ['fromScan' => str_contains((string) $request->session()->get('staff.intended'), '/attendance/scan/')]);
    }

    public function login(Request $request)
    {
        $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'pin' => ['required', 'digits:4'],
        ], [
            'phone.required' => 'अपना मोबाइल नंबर डालें।',
            'pin.required' => 'अपना 4 अंकों का PIN डालें।',
            'pin.digits' => 'PIN ठीक 4 अंकों का होना चाहिए।',
        ]);

        $key = 'staff-login:'.Employee::normalizePhone($request->input('phone')).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);
            throw ValidationException::withMessages(['pin' => "बहुत बार गलत PIN डाला गया। {$minutes} मिनट बाद फिर कोशिश करें।"]);
        }

        $employee = Employee::forPhone($request->input('phone'));

        if (! $employee || ! $employee->checkPin($request->input('pin'))) {
            RateLimiter::hit($key, 15 * 60);
            throw ValidationException::withMessages(['pin' => 'मोबाइल नंबर या PIN गलत है। PIN भूल गए हों तो HR से नया PIN लें।']);
        }
        if ($employee->status !== 'active') {
            throw ValidationException::withMessages(['phone' => 'आपका खाता सक्रिय नहीं है। कृपया HR से संपर्क करें।']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->put(EnsureStaffSignedIn::SESSION_KEY, $employee->id);

        return redirect()->to($request->session()->pull('staff.intended', route('staff.home')));
    }

    public function logout(Request $request)
    {
        $request->session()->forget([EnsureStaffSignedIn::SESSION_KEY, 'staff.intended']);
        $request->session()->regenerateToken();

        return redirect()->route('staff.login')->with('status', 'आप लॉग आउट हो गए हैं।');
    }

    public function home(Request $request)
    {
        $employee = $request->attributes->get('staff');

        return view('staff.home', [
            'employee' => $employee,
            'today' => Attendance::where('employee_id', $employee->id)->whereDate('date', today())->first(),
            'recent' => Attendance::where('employee_id', $employee->id)->whereDate('date', '>=', today()->subDays(13))->orderByDesc('date')->get(),
            'lastScan' => AttendanceScan::where('employee_id', $employee->id)->latest('scanned_at')->first(),
        ]);
    }

    /** The QR code's link: opening it (by scanning) marks attendance and shows the result. */
    public function scan(Request $request, string $token)
    {
        $employee = $request->attributes->get('staff');
        $qr = AttendanceQrCode::where('token', $token)->first();

        $result = QrAttendance::scan($employee, $qr, now(), $request->ip(), $request->userAgent());

        // Show the result on a fresh page so a refresh doesn't scan again.
        return redirect()->route('staff.result')->with('scan', [
            'ok' => $result['ok'], 'result' => $result['result'], 'title' => $result['title'], 'message' => $result['message'], 'at' => now()->format('d-m-Y h:i:s A'),
        ]);
    }

    public function result(Request $request)
    {
        $scan = $request->session()->get('scan');

        return $scan ? view('staff.result', ['scan' => $scan, 'employee' => $request->attributes->get('staff')]) : redirect()->route('staff.home');
    }
}
