<?php

use App\Mail\PasswordResetOtpMail;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

uses(LazilyRefreshDatabase::class);

it('sends a four digit otp and stores only its hash with a five minute expiry', function () {
    Mail::fake();

    $user = User::factory()->create([
        'email' => 'otp.user@example.com',
    ]);
    $otp = null;

    $this->postJson('/api/v1/auth/password/forgot', [
        'email' => $user->email,
    ])->assertOk()
        ->assertJsonPath('success', true);

    Mail::assertSent(PasswordResetOtpMail::class, function (PasswordResetOtpMail $mail) use (&$otp, $user): bool {
        $otp = $mail->otp;

        return $mail->hasTo($user->email);
    });

    expect($otp)->toMatch('/^\d{4}$/');

    $record = DB::table('password_resets')->where('email', $user->email)->first();

    expect($record)->not->toBeNull()
        ->and(Hash::check($otp, $record->otp_hash))->toBeTrue()
        ->and($record->otp_hash)->not->toBe($otp)
        ->and($record->attempts)->toBe(0)
        ->and($record->verified_at)->toBeNull();

    expect(abs(Carbon::parse($record->expires_at)->timestamp - now()->addMinutes(5)->timestamp))
        ->toBeLessThanOrEqual(1);
});

it('returns the same generic response for an unknown email without sending mail', function () {
    Mail::fake();

    $response = $this->postJson('/api/v1/auth/password/forgot', [
        'email' => 'unknown@example.com',
    ]);

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'If the account exists, a password reset code has been sent.');

    Mail::assertNothingSent();
    $this->assertDatabaseCount('password_resets', 0);
});

it('does not resend an otp before sixty seconds have elapsed', function () {
    Mail::fake();

    $user = User::factory()->create([
        'email' => 'resend.wait@example.com',
    ]);

    $payload = ['email' => $user->email];

    $this->postJson('/api/v1/auth/password/forgot', $payload)->assertOk();

    $firstRecord = DB::table('password_resets')->where('email', $user->email)->first();

    $this->postJson('/api/v1/auth/password/forgot', $payload)->assertOk();

    $secondRecord = DB::table('password_resets')->where('email', $user->email)->first();

    Mail::assertSentTimes(PasswordResetOtpMail::class, 1);

    expect($secondRecord->otp_hash)->toBe($firstRecord->otp_hash)
        ->and($secondRecord->sent_at)->toBe($firstRecord->sent_at);
});

it('allows a new otp after sixty seconds and invalidates the previous code', function () {
    Mail::fake();

    $user = User::factory()->create([
        'email' => 'resend.allowed@example.com',
    ]);

    $payload = ['email' => $user->email];

    $this->postJson('/api/v1/auth/password/forgot', $payload)->assertOk();

    $firstRecord = DB::table('password_resets')->where('email', $user->email)->first();

    $this->travel(61)->seconds();

    $this->postJson('/api/v1/auth/password/forgot', $payload)->assertOk();

    $sentOtps = [];

    Mail::assertSent(PasswordResetOtpMail::class, function (PasswordResetOtpMail $mail) use (&$sentOtps): bool {
        $sentOtps[] = $mail->otp;

        return true;
    });

    $secondRecord = DB::table('password_resets')->where('email', $user->email)->first();

    Mail::assertSentTimes(PasswordResetOtpMail::class, 2);

    expect($secondRecord->otp_hash)->not->toBe($firstRecord->otp_hash)
        ->and(Hash::check($sentOtps[1], $secondRecord->otp_hash))->toBeTrue();
});

it('verifies a valid otp and returns a hashed temporary reset token', function () {
    Mail::fake();

    $user = User::factory()->create([
        'email' => 'verify.otp@example.com',
    ]);

    $this->postJson('/api/v1/auth/password/forgot', [
        'email' => $user->email,
    ])->assertOk();

    $otp = null;

    Mail::assertSent(PasswordResetOtpMail::class, function (PasswordResetOtpMail $mail) use (&$otp): bool {
        $otp = $mail->otp;

        return true;
    });

    $response = $this->postJson('/api/v1/auth/password/verify-otp', [
        'email' => $user->email,
        'otp_code' => $otp,
    ]);

    $response->assertOk()
        ->assertJsonPath('success', true);

    $resetToken = $response->json('data.reset_token');
    $record = DB::table('password_resets')->where('email', $user->email)->first();

    expect($resetToken)->toBeString()
        ->and(strlen($resetToken))->toBeGreaterThanOrEqual(40)
        ->and(Hash::check($resetToken, $record->reset_token_hash))->toBeTrue()
        ->and($record->reset_token_hash)->not->toBe($resetToken)
        ->and($record->verified_at)->not->toBeNull();
});

it('locks otp verification after five incorrect attempts', function () {
    Mail::fake();

    $user = User::factory()->create([
        'email' => 'otp.lock@example.com',
    ]);

    $this->postJson('/api/v1/auth/password/forgot', [
        'email' => $user->email,
    ])->assertOk();

    $actualOtp = null;

    Mail::assertSent(PasswordResetOtpMail::class, function (PasswordResetOtpMail $mail) use (&$actualOtp): bool {
        $actualOtp = $mail->otp;

        return true;
    });

    $wrongOtp = $actualOtp === '0000' ? '9999' : '0000';

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/api/v1/auth/password/verify-otp', [
            'email' => $user->email,
            'otp_code' => $wrongOtp,
        ])->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/password/verify-otp', [
        'email' => $user->email,
        'otp_code' => $actualOtp,
    ])->assertUnprocessable();

    expect(DB::table('password_resets')->where('email', $user->email)->value('attempts'))->toBe(5);
});

it('rejects an otp after its five minute expiry', function () {
    Mail::fake();

    $user = User::factory()->create([
        'email' => 'otp.expired@example.com',
    ]);

    $this->postJson('/api/v1/auth/password/forgot', [
        'email' => $user->email,
    ])->assertOk();

    $otp = null;

    Mail::assertSent(PasswordResetOtpMail::class, function (PasswordResetOtpMail $mail) use (&$otp): bool {
        $otp = $mail->otp;

        return true;
    });

    $this->travel(6)->minutes();

    $this->postJson('/api/v1/auth/password/verify-otp', [
        'email' => $user->email,
        'otp_code' => $otp,
    ])->assertUnprocessable();
});

it('resets the password and revokes all existing api tokens', function () {
    Mail::fake();

    $user = User::factory()->create([
        'email' => 'reset.success@example.com',
        'password' => 'OldPassword123',
    ]);
    $user->createToken('android-device');
    $user->createToken('web-device');

    $this->postJson('/api/v1/auth/password/forgot', [
        'email' => $user->email,
    ])->assertOk();

    $otp = null;

    Mail::assertSent(PasswordResetOtpMail::class, function (PasswordResetOtpMail $mail) use (&$otp): bool {
        $otp = $mail->otp;

        return true;
    });

    $verificationResponse = $this->postJson('/api/v1/auth/password/verify-otp', [
        'email' => $user->email,
        'otp_code' => $otp,
    ])->assertOk();

    $resetToken = $verificationResponse->json('data.reset_token');

    $this->postJson('/api/v1/auth/password/reset', [
        'email' => $user->email,
        'reset_token' => $resetToken,
        'new_password' => 'NewPassword123',
        'new_password_confirmation' => 'NewPassword123',
    ])->assertOk()
        ->assertJsonPath('success', true);

    $user->refresh();

    expect(Hash::check('NewPassword123', $user->password))->toBeTrue()
        ->and(Hash::check('OldPassword123', $user->password))->toBeFalse();

    $this->assertDatabaseCount('personal_access_tokens', 0);
    $this->assertDatabaseMissing('password_resets', [
        'email' => $user->email,
    ]);
});

it('rejects a reset request with an invalid reset token', function () {
    $user = User::factory()->create([
        'email' => 'reset.invalid@example.com',
        'password' => 'OldPassword123',
    ]);

    $this->postJson('/api/v1/auth/password/reset', [
        'email' => $user->email,
        'reset_token' => str_repeat('x', 64),
        'new_password' => 'NewPassword123',
        'new_password_confirmation' => 'NewPassword123',
    ])->assertUnprocessable();

    expect(Hash::check('OldPassword123', $user->refresh()->password))->toBeTrue();
});

it('requires a strong password when resetting an account password', function () {
    $user = User::factory()->create([
        'email' => 'reset.weak@example.com',
    ]);

    DB::table('password_resets')->insert([
        'email' => $user->email,
        'purpose' => 'password_reset',
        'otp_hash' => Hash::make('1234'),
        'expires_at' => now()->addMinutes(5),
        'sent_at' => now()->subMinute(),
        'attempts' => 0,
        'verified_at' => now(),
        'reset_token_hash' => Hash::make(str_repeat('a', 64)),
        'reset_token_expires_at' => now()->addMinutes(10),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->postJson('/api/v1/auth/password/reset', [
        'email' => $user->email,
        'reset_token' => str_repeat('a', 64),
        'new_password' => 'OnlyLetters',
        'new_password_confirmation' => 'OnlyLetters',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('new_password');
});
