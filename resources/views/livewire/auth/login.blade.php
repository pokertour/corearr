<?php

use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Component;

new class extends Component {
    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    protected int $maxAttemptsPerIp = 5;

    protected int $maxAttemptsPerEmail = 20;

    protected int $decaySeconds = 60;

    public function login()
    {
        $this->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
        ]);

        $ipKey = $this->throttleKey();
        $emailKey = 'login-email:'.Str::lower($this->email);

        if (RateLimiter::tooManyAttempts($ipKey, $this->maxAttemptsPerIp) || RateLimiter::tooManyAttempts($emailKey, $this->maxAttemptsPerEmail)) {
            event(new Lockout(request()));
            $seconds = max(RateLimiter::availableIn($ipKey), RateLimiter::availableIn($emailKey));
            $this->addError('email', trans('auth.throttle', ['seconds' => $seconds]));
            $this->dispatch('notify', title: __('messages.login_rate_limited_title'), message: trans('auth.throttle', ['seconds' => $seconds]), type: 'error');

            return;
        }

        $user = User::where('email', Str::lower($this->email))->first();

        // Always hash something so response time doesn't reveal whether the account exists.
        $passwordMatches = Hash::check($this->password, $user?->password ?? '$2y$12$'.str_repeat('a', 53));

        if ($user && $passwordMatches) {
            RateLimiter::clear($ipKey);
            RateLimiter::clear($emailKey);

            if ($user->two_factor_secret && $user->two_factor_confirmed_at) {
                session()->regenerate();
                session()->put('login.id', $user->id);
                session()->put('login.remember', $this->remember);

                return redirect()->route('two-factor.login');
            }

            Auth::login($user, $this->remember);
            session()->regenerate();

            return redirect()->intended(route('dashboard'));
        }

        event(new Failed('web', $user, ['email' => Str::lower($this->email)]));
        RateLimiter::hit($ipKey, $this->decaySeconds);
        RateLimiter::hit($emailKey, $this->decaySeconds);
        $this->reset('password');
        $this->addError('email', trans('auth.failed'));
        $this->dispatch('notify', title: __('messages.login_failed_title'), message: __('auth.failed'), type: 'error');
    }

    protected function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->email).'|'.request()->ip());
    }
};

?>

<x-auth-card :title="__('messages.login_title')" :subtitle="__('messages.login_subtitle')">
    <form class="space-y-5" wire:submit="login">
        <div>
            <label for="email" class="field-label">{{ __('messages.email') }}</label>
            <div class="relative">
                <svg class="absolute left-3.5 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-400 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 12a4 4 0 10-8 0 4 4 0 008 0zm0 0v1.5a2.5 2.5 0 005 0V12a9 9 0 10-9 9m4.5-1.206a8.959 8.959 0 01-4.5 1.207"/></svg>
                <input wire:model="email" id="email" type="email" autocomplete="username" required autofocus class="field py-3 pl-10" placeholder="admin@corearr.local">
            </div>
            @error('email') <p class="text-xs text-red-500 mt-1.5">{{ $message }}</p> @enderror
        </div>

        <div x-data="{ show: false }">
            <div class="flex items-center justify-between">
                <label for="password" class="field-label">{{ __('messages.password_label') }}</label>
                <a href="{{ route('password.request') }}" wire:navigate class="text-xs font-semibold text-core-primary hover:underline mb-1.5">{{ __('messages.forgot_password') }}</a>
            </div>
            <div class="relative">
                <svg class="absolute left-3.5 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-400 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                <input wire:model="password" id="password" :type="show ? 'text' : 'password'" autocomplete="current-password" required class="field py-3 pl-10 pr-11" placeholder="••••••••••••">
                <button type="button" @click="show = !show" class="absolute inset-y-0 right-0 px-3.5 text-zinc-400 hover:text-zinc-600 dark:hover:text-zinc-200 cursor-pointer" :aria-label="show ? 'Hide' : 'Show'">
                    <svg x-show="!show" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                    <svg x-show="show" x-cloak class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M3 3l18 18"/></svg>
                </button>
            </div>
        </div>

        <label class="flex items-center gap-2.5 text-sm text-zinc-600 dark:text-zinc-300 cursor-pointer select-none">
            <input wire:model="remember" type="checkbox" class="w-4 h-4 rounded border-zinc-300 dark:border-zinc-700 accent-sky-500">
            {{ __('messages.remember_me') }}
        </label>

        <button type="submit" class="btn btn-primary w-full py-3 text-base" wire:loading.attr="disabled" wire:target="login">
            <svg wire:loading wire:target="login" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
            {{ __('messages.login_button') }}
        </button>
    </form>
</x-auth-card>
