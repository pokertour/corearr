<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Log;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/**
 * Writes authentication events to the log, tagged for the Logivelle "security" stream.
 * Passwords, codes and tokens are never included.
 */
class LogSecurityEvents
{
    public const STREAM = 'security';

    public function handleLogin(Login $event): void
    {
        $this->log('info', 'Login successful', $event->user?->email);
    }

    public function handleFailed(Failed $event): void
    {
        $this->log('warning', 'Login refused', $event->user?->email ?? ($event->credentials['email'] ?? null));
    }

    public function handleLockout(Lockout $event): void
    {
        $this->log('warning', 'Login locked out after too many attempts', $event->request->input('email'));
    }

    public function handleLogout(Logout $event): void
    {
        $this->log('info', 'Logout', $event->user?->email);
    }

    public function handlePasswordReset(PasswordReset $event): void
    {
        $this->log('warning', 'Password reset', $event->user->email ?? null);
    }

    public function handleTwoFactorConfirmed(TwoFactorAuthenticationConfirmed $event): void
    {
        $this->log('warning', 'Two-factor authentication enabled', $event->user->email ?? null);
    }

    public function handleTwoFactorDisabled(TwoFactorAuthenticationDisabled $event): void
    {
        $this->log('warning', 'Two-factor authentication disabled', $event->user->email ?? null);
    }

    public function handleTwoFactorFailed(TwoFactorAuthenticationFailed $event): void
    {
        $this->log('warning', 'Two-factor code refused', $event->user->email ?? null);
    }

    public function handleRecoveryCodesGenerated(RecoveryCodesGenerated $event): void
    {
        $this->log('warning', 'Two-factor recovery codes regenerated', $event->user->email ?? null);
    }

    public function handleRecoveryCodeReplaced(RecoveryCodeReplaced $event): void
    {
        $this->log('warning', 'Two-factor recovery code used', $event->user->email ?? null);
    }

    private function log(string $level, string $message, ?string $email): void
    {
        $request = request();

        Log::log($level, trim(sprintf('%s%s from %s', $message, $email ? ' for '.$email : '', $request->ip() ?? 'unknown')), [
            'logivelle_stream' => self::STREAM,
        ]);
    }
}
