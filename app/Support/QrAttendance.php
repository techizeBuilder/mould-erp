<?php

namespace App\Support;

use App\Models\Attendance;
use App\Models\AttendanceQrCode;
use App\Models\AttendanceScan;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\Shift;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Marks attendance from a QR scan: the first scan of the day is the in-time, the next one the out-time.
 * When a scan can't be accepted the employee is told why, in Hindi, and every scan is logged for HR.
 *
 * Result: ['ok' => bool, 'result' => in|out|rejected, 'reason' => ?string, 'title' => string, 'message' => string, 'attendance' => ?Attendance]
 */
class QrAttendance
{
    /** A second scan sooner than this after the in-time is taken as a double scan, not the out-time. */
    public const MIN_GAP_MINUTES = 10;

    /** An overnight shift's out-scan is accepted until this long after the shift ends the next morning. */
    public const OVERNIGHT_GRACE_HOURS = 4;

    public const STATUS_HINDI = [
        'present' => 'उपस्थित',
        'half_day' => 'आधा दिन',
        'absent' => 'अनुपस्थित',
        'paid_leave' => 'सवेतन छुट्टी',
        'unpaid_leave' => 'बिना वेतन छुट्टी',
        'weekly_off' => 'साप्ताहिक छुट्टी',
        'holiday' => 'अवकाश',
    ];

    public static function scan(Employee $employee, ?AttendanceQrCode $qr, ?Carbon $now = null, ?string $ip = null, ?string $agent = null): array
    {
        $now ??= now();
        $result = DB::transaction(fn () => self::decide($employee, $qr, $now->copy()->seconds(0)));

        AttendanceScan::create([
            'employee_id' => $employee->id,
            'qr_code_id' => $qr?->id,
            'scanned_at' => $now,
            'result' => $result['result'],
            'reason' => $result['reason'],
            'message' => mb_substr($result['title'].' '.$result['message'], 0, 500),
            'ip' => $ip,
            'user_agent' => $agent ? mb_substr($agent, 0, 255) : null,
        ]);

        return $result;
    }

    protected static function decide(Employee $employee, ?AttendanceQrCode $qr, Carbon $now): array
    {
        $today = $now->copy()->startOfDay();

        if (! $qr) {
            return self::reject('invalid_qr', 'यह QR कोड सही नहीं है।', 'कृपया ऑफिस / गेट पर लगा हाजिरी वाला QR कोड ही स्कैन करें।');
        }
        if ($qr->revoked_at) {
            return self::reject('old_qr', 'यह पुराना QR कोड है।', 'यह QR कोड बंद किया जा चुका है। गेट पर लगा नया QR कोड स्कैन करें या HR से संपर्क करें।');
        }
        if ($employee->status !== 'active' || ($employee->leaving_date && $employee->leaving_date->lt($today))) {
            return self::reject('inactive', 'आपका खाता सक्रिय नहीं है।', 'कंपनी के रिकॉर्ड में आप अभी कार्यरत नहीं हैं, इसलिए हाजिरी नहीं लग सकती। कृपया HR से संपर्क करें।');
        }
        if ($employee->joining_date->gt($today)) {
            return self::reject('not_joined', 'आपकी जॉइनिंग अभी शुरू नहीं हुई है।', 'आपकी जॉइनिंग तारीख '.$employee->joining_date->format('d-m-Y').' है। उस दिन से हाजिरी लगेगी।');
        }

        // A night shift that started yesterday: this morning's scan closes yesterday's attendance.
        $yesterday = $today->copy()->subDay();
        $open = Attendance::where('employee_id', $employee->id)->whereDate('date', $yesterday)->lockForUpdate()->first();
        $yesterdayShift = $employee->shiftOn($yesterday);
        if ($open && $open->in_time && ! $open->out_time && in_array($open->status, ['present', 'half_day'], true)
            && $yesterdayShift?->isOvernight()
            && $now->lte($today->copy()->setTimeFromTimeString($yesterdayShift->end_time)->addHours(self::OVERNIGHT_GRACE_HOURS))) {
            return self::markOut($open, $yesterdayShift, $now, $yesterday);
        }

        if (PayrollRun::whereDate('month', $today->copy()->startOfMonth())->where('status', 'finalized')->exists()) {
            return self::reject('payroll_locked', 'इस महीने की हाजिरी बंद हो चुकी है।', 'इस महीने का वेतन (payroll) फाइनल हो चुका है, इसलिए अब हाजिरी नहीं लगाई जा सकती। कृपया HR से संपर्क करें।');
        }

        $shift = $employee->shiftOn($today);
        $record = Attendance::where('employee_id', $employee->id)->whereDate('date', $today)->lockForUpdate()->first();

        if ($record && ! in_array($record->status, ['present', 'half_day'], true)) {
            $status = self::STATUS_HINDI[$record->status] ?? $record->status;

            return self::reject('marked_by_hr', 'आज की हाजिरी पहले से दर्ज है।', "HR ने आज ({$today->format('d-m-Y')}) आपको \"{$status}\" दर्ज किया है। अगर आप काम पर हैं, तो HR से इसे ठीक करवाएँ।");
        }

        if (! $record || ! $record->in_time) {
            return self::markIn($employee, $record, $shift, $now, $today);
        }

        if (! $record->out_time) {
            $since = (int) Carbon::parse($today->toDateString().' '.$record->in_time)->diffInMinutes($now, false);
            if ($since < self::MIN_GAP_MINUTES) {
                return self::reject('too_soon', 'आपकी हाजिरी अभी-अभी लग चुकी है।', 'आपका आगमन '.self::time($record->in_time).' बजे दर्ज हो चुका है। दोबारा स्कैन करने की ज़रूरत नहीं है। काम खत्म होने पर जाते समय स्कैन करें — प्रस्थान दर्ज हो जाएगा।');
            }

            return self::markOut($record, $shift, $now, $today);
        }

        return self::reject('already_done', 'आज की हाजिरी पूरी हो चुकी है।', 'आज आगमन '.self::time($record->in_time).' बजे और प्रस्थान '.self::time($record->out_time).' बजे दर्ज है। अगर कुछ गलत है तो HR से संपर्क करें।');
    }

    protected static function markIn(Employee $employee, ?Attendance $record, ?Shift $shift, Carbon $now, Carbon $date): array
    {
        $late = self::lateMinutes($shift, $now);
        $record ??= new Attendance(['employee_id' => $employee->id, 'date' => $date->toDateString()]);
        $record->fill([
            'status' => 'present',
            'shift_id' => $shift?->id,
            'in_time' => $now->format('H:i'),
            'remarks' => $late ? "Late by {$late} min (QR)" : 'QR scan',
        ]);
        $record->source = 'qr';
        $record->save();

        $notes = [];
        if ($late) {
            $notes[] = "आप शिफ्ट समय से {$late} मिनट देर से आए हैं।";
        }
        if ($employee->isWeeklyOff($date)) {
            $notes[] = 'आज आपकी साप्ताहिक छुट्टी का दिन है, फिर भी आपकी हाजिरी दर्ज की गई है।';
        }
        $notes[] = 'जाते समय फिर से स्कैन करें, ताकि प्रस्थान का समय दर्ज हो।';

        return [
            'ok' => true, 'result' => 'in', 'reason' => null, 'attendance' => $record,
            'title' => 'हाजिरी लग गई! आगमन: '.$now->format('h:i A'),
            'message' => $date->format('d-m-Y').' – '.implode(' ', $notes),
        ];
    }

    protected static function markOut(Attendance $record, ?Shift $shift, Carbon $now, Carbon $date): array
    {
        $out = $now->format('H:i');
        $record->out_time = $out;
        $record->overtime_hours = Attendance::overtimeFrom($record->in_time, $out, $shift) ?? 0;
        $record->source = 'qr';
        $record->save();

        $worked = Shift::minutesBetween($record->in_time, $out);

        return [
            'ok' => true, 'result' => 'out', 'reason' => null, 'attendance' => $record,
            'title' => 'प्रस्थान दर्ज हो गया! समय: '.$now->format('h:i A'),
            'message' => $date->format('d-m-Y').' – आगमन '.self::time($record->in_time).', प्रस्थान '.self::time($out).'। कुल समय: '.intdiv($worked, 60).' घंटे '.($worked % 60).' मिनट।'
                .((float) $record->overtime_hours > 0 ? ' ओवरटाइम: '.(float) $record->overtime_hours.' घंटे।' : ''),
        ];
    }

    /** Minutes late beyond the shift's grace, for a scan near the shift start; 0 when on time or unknown. */
    protected static function lateMinutes(?Shift $shift, Carbon $now): int
    {
        if (! $shift) {
            return 0;
        }

        $start = $now->copy()->setTimeFromTimeString($shift->start_time);
        $late = (int) $start->diffInMinutes($now, false);

        // Only count it as late within the shift itself (an early-morning scan for a night shift isn't "late").
        return $late > (int) $shift->grace_minutes && $late < $shift->workMinutes() + $shift->break_minutes ? $late : 0;
    }

    protected static function reject(string $reason, string $title, string $message): array
    {
        return ['ok' => false, 'result' => 'rejected', 'reason' => $reason, 'title' => $title, 'message' => $message, 'attendance' => null];
    }

    protected static function time(string $time): string
    {
        return Carbon::createFromTimeString($time)->format('h:i A');
    }
}
