<?php

namespace App\Http\Controllers;

use App\Mail\PasswordOtpMail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Forgot password on the ERP login: a 6-digit code is emailed, then used to set a new password. */
class PasswordResetController extends Controller
{
    private const MINUTES = 10;

    private const MAX_ATTEMPTS = 5;

    public function request()
    {
        return view('auth.forgot-password');
    }

    /** The reply is the same whether or not the email has an account, so accounts can't be probed. */
    public function send(Request $request)
    {
        $email = Str::lower($request->validate(['email' => ['required', 'email', 'max:255']])['email']);

        $key = 'password-otp-send:'.$email.'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 3)) {
            throw ValidationException::withMessages(['email' => 'Too many codes requested. Please try again in '.ceil(RateLimiter::availableIn($key) / 60).' minutes.']);
        }
        RateLimiter::hit($key, 15 * 60);

        $request->session()->put('password_reset_email', $email);
        $request->session()->forget('password_reset_test_code');
        Cache::forget($this->cacheKey($email));

        if ($user = User::where('email', $email)->where('is_active', true)->first()) {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            Cache::put($this->cacheKey($email), ['hash' => Hash::make($code), 'attempts' => 0, 'expires' => now()->addMinutes(self::MINUTES)], now()->addMinutes(self::MINUTES));

            try {
                Mail::to($user->email)->send(new PasswordOtpMail($user, $code, self::MINUTES));
            } catch (Throwable $e) {
                Log::error('Password OTP mail failed', ['user' => $user->id, 'error' => $e->getMessage()]);
                Cache::forget($this->cacheKey($email));

                throw ValidationException::withMessages(['email' => "The code couldn't be emailed. Please contact the administrator."]);
            }

            // Local testing only: mail goes to the log file, so the code is also shown on the next screen.
            if (app()->isLocal() && config('mail.default') === 'log') {
                $request->session()->put('password_reset_test_code', $code);
            }
        }

        return redirect()->route('password.reset')->with('status', "If {$email} has an active account, a 6-digit code has been emailed to it.");
    }

    public function form(Request $request)
    {
        if (! $request->session()->has('password_reset_email')) {
            return redirect()->route('password.request');
        }

        return view('auth.reset-password', [
            'email' => $request->session()->get('password_reset_email'),
            'testCode' => $request->session()->get('password_reset_test_code'),
        ]);
    }

    public function reset(Request $request)
    {
        $email = $request->session()->get('password_reset_email');
        if (! $email) {
            return redirect()->route('password.request');
        }

        $data = $request->validate([
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ], ['code.digits' => 'The code has 6 digits.']);

        $entry = Cache::get($this->cacheKey($email));
        $user = User::where('email', $email)->where('is_active', true)->first();

        if (! $entry || ! $user) {
            throw ValidationException::withMessages(['code' => 'This code is wrong or has expired. Ask for a new one.']);
        }

        if (! Hash::check($data['code'], $entry['hash'])) {
            $entry['attempts']++;
            $entry['attempts'] >= self::MAX_ATTEMPTS
                ? Cache::forget($this->cacheKey($email))
                : Cache::put($this->cacheKey($email), $entry, $entry['expires']);

            throw ValidationException::withMessages(['code' => 'This code is wrong or has expired. Ask for a new one.']);
        }

        $user->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();

        // Anyone still signed in with the old password is signed out.
        if (config('session.driver') === 'database') {
            DB::table(config('session.table'))->where('user_id', $user->id)->delete();
        }

        Cache::forget($this->cacheKey($email));
        $request->session()->forget(['password_reset_email', 'password_reset_test_code']);

        return redirect()->route('login')->with('status', 'Password changed. Sign in with your new password.');
    }

    private function cacheKey(string $email): string
    {
        return 'password-otp:'.hash('sha256', $email);
    }
}
