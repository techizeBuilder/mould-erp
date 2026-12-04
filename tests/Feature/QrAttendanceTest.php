<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceQrCode;
use App\Models\AttendanceScan;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class QrAttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected Employee $employee;

    protected Shift $shift;

    protected AttendanceQrCode $qr;

    protected function setUp(): void
    {
        parent::setUp();
        // Tuesday 1 Dec 2026, shift 09:00–18:00 with 10 min grace; weekly off on Sunday.
        $this->travelTo(Carbon::parse('2026-12-01 08:55:00'));

        $this->shift = Shift::create(['name' => 'General', 'start_time' => '09:00', 'end_time' => '18:00', 'break_minutes' => 60, 'grace_minutes' => 10, 'colour' => 'sky', 'is_active' => true]);
        $this->employee = Employee::create([
            'name' => 'Ravi Kumar', 'phone' => '+91 98765-43210', 'employment_type' => 'permanent', 'joining_date' => '2026-01-01',
            'weekly_off' => 0, 'status' => 'active', 'shift_id' => $this->shift->id,
        ]);
        $this->employee->setPin('4821');
        $this->employee->save();
        $this->qr = AttendanceQrCode::issue(null);
    }

    protected function signIn(): void
    {
        $this->post('/staff/login', ['phone' => '9876543210', 'pin' => '4821'])->assertSessionHasNoErrors();
    }

    /** Scans and returns the result page's text. */
    protected function scan(?string $token = null)
    {
        $this->get('/attendance/scan/'.($token ?? $this->qr->token))->assertRedirect('/staff/result');

        return $this->get('/staff/result')->assertOk();
    }

    protected function today(): ?Attendance
    {
        return Attendance::where('employee_id', $this->employee->id)->whereDate('date', today())->first();
    }

    public function test_sign_in_with_mobile_and_pin(): void
    {
        $this->get('/staff')->assertRedirect('/staff/login');
        $this->post('/staff/login', ['phone' => '9876543210', 'pin' => '1111'])->assertSessionHasErrors('pin');
        $this->post('/staff/login', ['phone' => '9876543210', 'pin' => '48'])->assertSessionHasErrors('pin');
        $this->signIn();
        $this->get('/staff')->assertOk()->assertSee('Ravi Kumar')->assertSee('अभी हाजिरी नहीं लगी');

        // An ERP user page stays closed: this is not an ERP login.
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_wrong_pins_are_throttled(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/staff/login', ['phone' => '9876543210', 'pin' => '0000']);
        }
        $this->post('/staff/login', ['phone' => '9876543210', 'pin' => '4821'])->assertSessionHasErrors('pin');
        $this->assertStringContainsString('मिनट बाद', session('errors')->first('pin'));
    }

    public function test_scanning_before_sign_in_marks_after_sign_in(): void
    {
        $this->get('/attendance/scan/'.$this->qr->token)->assertRedirect('/staff/login');
        $this->get('/staff/login')->assertSee('लॉग इन के बाद आपकी हाजिरी अपने-आप दर्ज हो जाएगी');

        $this->post('/staff/login', ['phone' => '9876543210', 'pin' => '4821'])->assertRedirect('/attendance/scan/'.$this->qr->token);
        $this->get('/attendance/scan/'.$this->qr->token);
        $this->assertSame('08:55', substr($this->today()->in_time, 0, 5));
    }

    public function test_first_scan_is_in_and_next_is_out(): void
    {
        $this->signIn();
        $this->scan()->assertSee('हाजिरी लग गई! आगमन: 08:55 AM');
        $attendance = $this->today();
        $this->assertSame(['present', 'qr', $this->shift->id], [$attendance->status, $attendance->source, $attendance->shift_id]);

        // A double scan right after isn't taken as leaving.
        $this->travel(3)->minutes();
        $this->scan()->assertSee('हाजिरी नहीं लगी')->assertSee('आपकी हाजिरी अभी-अभी लग चुकी है');
        $this->assertNull($this->today()->out_time);

        $this->travelTo(Carbon::parse('2026-12-01 19:25:00'));
        $this->scan()->assertSee('प्रस्थान दर्ज हो गया! समय: 07:25 PM')->assertSee('10 घंटे 30 मिनट')->assertSee('ओवरटाइम: 1.5 घंटे');
        $this->assertSame('19:25', substr($this->today()->out_time, 0, 5));
        $this->assertSame(1.5, (float) $this->today()->overtime_hours);

        $this->travel(1)->hours();
        $this->scan()->assertSee('आज की हाजिरी पूरी हो चुकी है');

        $this->assertSame(['in', 'rejected', 'out', 'rejected'], AttendanceScan::orderBy('id')->pluck('result')->all());
    }

    public function test_late_arrival_is_noted(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 09:25:00'));
        $this->signIn();
        $this->scan()->assertSee('25 मिनट देर से');
        $this->assertSame('Late by 25 min (QR)', $this->today()->remarks);
    }

    public function test_reasons_in_hindi_when_not_marked(): void
    {
        $this->signIn();

        $this->scan('not-a-real-code')->assertSee('यह QR कोड सही नहीं है');

        $old = $this->qr;
        $this->qr = AttendanceQrCode::issue(null);
        $this->scan($old->token)->assertSee('यह पुराना QR कोड है');

        Attendance::create(['employee_id' => $this->employee->id, 'date' => today()->toDateString(), 'status' => 'paid_leave']);
        $this->scan()->assertSee('आज की हाजिरी पहले से दर्ज है')->assertSee('सवेतन छुट्टी');
        Attendance::query()->delete();

        PayrollRun::forceCreate(['month' => '2026-12-01', 'status' => 'finalized']);
        $this->scan()->assertSee('इस महीने की हाजिरी बंद हो चुकी है');
        PayrollRun::query()->delete();

        $this->employee->forceFill(['joining_date' => '2026-12-10'])->save();
        $this->scan()->assertSee('आपकी जॉइनिंग अभी शुरू नहीं हुई है')->assertSee('10-12-2026');

        $this->assertNull($this->today());
        $this->assertSame(5, AttendanceScan::where('result', 'rejected')->count());
    }

    public function test_employee_who_left_is_signed_out(): void
    {
        $this->signIn();
        $this->employee->forceFill(['status' => 'left', 'leaving_date' => '2026-11-30'])->save();
        $this->get('/attendance/scan/'.$this->qr->token)->assertRedirect('/staff/login');
        $this->post('/staff/login', ['phone' => '9876543210', 'pin' => '4821'])->assertSessionHasErrors('phone');
        $this->assertNull($this->today());
    }

    public function test_night_shift_out_scan_closes_yesterday(): void
    {
        $night = Shift::create(['name' => 'Night', 'start_time' => '20:00', 'end_time' => '08:00', 'break_minutes' => 60, 'grace_minutes' => 10, 'colour' => 'violet', 'is_active' => true]);
        $this->employee->forceFill(['shift_id' => $night->id])->save();

        $this->travelTo(Carbon::parse('2026-12-01 19:55:00'));
        $this->signIn();
        $this->scan()->assertSee('हाजिरी लग गई');

        $this->travelTo(Carbon::parse('2026-12-02 08:05:00'));
        $this->scan()->assertSee('प्रस्थान दर्ज हो गया')->assertSee('01-12-2026');

        $first = Attendance::whereDate('date', '2026-12-01')->sole();
        $this->assertSame(['19:55', '08:05'], [substr($first->in_time, 0, 5), substr($first->out_time, 0, 5)]);
        $this->assertSame(0, Attendance::whereDate('date', '2026-12-02')->count());
    }

    public function test_hr_sets_pin_and_gets_the_qr_page(): void
    {
        $hr = User::factory()->create();
        $hr->forceFill(['is_super_admin' => true])->save();
        $this->actingAs($hr);

        $this->get('/hr/attendance/qr')->assertOk()->assertSee($this->qr->token)->assertSee('Download PNG')->assertSee('qrcode-generator');

        $other = Employee::create(['name' => 'Sita', 'employment_type' => 'permanent', 'joining_date' => '2026-01-01', 'weekly_off' => 0, 'status' => 'active']);
        $form = fn (array $extra) => $extra + [
            'name' => 'Sita', 'employment_type' => 'permanent', 'joining_date' => '2026-01-01', 'weekly_off' => 0, 'status' => 'active',
        ];
        $this->put("/hr/employees/{$other->id}", $form(['pin' => '12']))->assertSessionHasErrors('pin');
        $this->put("/hr/employees/{$other->id}", $form(['pin' => '1234']))->assertSessionHasErrors('phone');           // no mobile
        $this->put("/hr/employees/{$other->id}", $form(['pin' => '1234', 'phone' => '9876543210']))->assertSessionHasErrors('phone'); // Ravi's
        $this->put("/hr/employees/{$other->id}", $form(['pin' => '1234', 'phone' => '9000000001']))->assertSessionHasNoErrors();
        $this->assertTrue($other->fresh()->checkPin('1234'));

        // Leaving the PIN blank keeps it; ticking remove clears it.
        $this->put("/hr/employees/{$other->id}", $form(['phone' => '9000000001']))->assertSessionHasNoErrors();
        $this->assertTrue($other->fresh()->checkPin('1234'));
        $this->put("/hr/employees/{$other->id}", $form(['phone' => '9000000001', 'remove_pin' => 1]))->assertSessionHasNoErrors();
        $this->assertFalse($other->fresh()->hasPin());

        // A new QR retires the old one.
        $this->post('/hr/attendance/qr')->assertRedirect();
        $this->assertNotNull($this->qr->fresh()->revoked_at);
    }
}
