<?php

namespace Tests\Feature;

use App\Mail\PasswordOtpMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private function sendCode(string $email): string
    {
        $code = '';
        $this->post('/forgot-password', ['email' => $email])->assertRedirect('/reset-password');
        Mail::assertSent(PasswordOtpMail::class, function (PasswordOtpMail $mail) use (&$code) {
            $code = $mail->code;

            return true;
        });

        return $code;
    }

    public function test_password_is_reset_with_the_emailed_code(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'a@erp.test']);

        $this->get('/login')->assertSee('Forgot password');
        $this->get('/forgot-password')->assertOk();
        $code = $this->sendCode('a@erp.test');
        $this->get('/reset-password')->assertOk()->assertDontSee('Local test code');

        $new = ['password' => 'Newpass123', 'password_confirmation' => 'Newpass123'];
        $this->post('/reset-password', ['code' => $code === '000000' ? '111111' : '000000'] + $new)->assertSessionHasErrors('code');
        $this->post('/reset-password', ['code' => $code] + $new)->assertRedirect('/login');
        $this->assertTrue(Hash::check('Newpass123', $user->fresh()->password));

        // A used code is dead.
        $this->post('/forgot-password', ['email' => 'nobody@erp.test']);
        $this->post('/reset-password', ['code' => $code] + $new)->assertSessionHasErrors('code');
    }

    public function test_code_locks_after_five_wrong_tries(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'a@erp.test']);
        $code = $this->sendCode('a@erp.test');
        $new = ['password' => 'Newpass123', 'password_confirmation' => 'Newpass123'];

        foreach (range(1, 5) as $i) {
            $this->post('/reset-password', ['code' => $code === '000000' ? '111111' : '000000'] + $new);
        }

        $this->post('/reset-password', ['code' => $code] + $new)->assertSessionHasErrors('code');
        $this->assertFalse(Hash::check('Newpass123', $user->fresh()->password));
    }

    public function test_unknown_and_inactive_accounts_get_the_same_reply_and_no_mail(): void
    {
        Mail::fake();
        User::factory()->create(['email' => 'off@erp.test', 'is_active' => false]);

        foreach (['nobody@erp.test', 'off@erp.test'] as $email) {
            $this->post('/forgot-password', ['email' => $email])->assertRedirect('/reset-password')->assertSessionHas('status');
        }

        Mail::assertNothingSent();
    }
}
