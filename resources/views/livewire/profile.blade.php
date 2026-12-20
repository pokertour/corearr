<?php

use App\Concerns\PasswordValidationRules;
use App\Enums\NotificationCategory;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('components.layouts.app')] #[Title('messages.profile')] class extends Component {
    use PasswordValidationRules;

    public string $name = '';

    public string $email = '';

    public string $locale = '';

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public bool $showQrcode = false;

    public string $twoFactorCode = '';

    /** @var array<string, bool> */
    public array $notificationPreferences = [];

    public function mount(): void
    {
        $user = auth()->user();
        $this->name = $user->name;
        $this->email = $user->email;
        $this->locale = $user->locale ?? 'en';

        foreach (NotificationCategory::configurable() as $category) {
            $this->notificationPreferences[$category->value] = $user->wantsNotification($category);
        }
    }

    public function updateProfile()
    {
        $user = auth()->user();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'locale' => ['required', Rule::in(['en', 'fr'])],
        ]);

        $user->update($validated);

        App::setLocale($this->locale);
        Session::put('locale', $this->locale);

        $this->dispatch('notify', title: __('messages.profile_updated'), type: 'success');

        return $this->redirect(route('profile'), navigate: true);
    }

    public function updatePassword(): void
    {
        $this->validate([
            'current_password' => $this->currentPasswordRules(),
            'password' => $this->passwordRules(),
        ]);

        auth()->user()->update([
            'password' => Hash::make($this->password),
        ]);

        Session::regenerate();
        Log::warning('Password changed for '.auth()->user()->email.' from '.request()->ip(), ['logivelle_stream' => 'security']);

        $this->reset(['current_password', 'password', 'password_confirmation']);
        $this->dispatch('notify', title: __('messages.password_changed'), type: 'success');
    }

    public function updatedNotificationPreferences(): void
    {
        $preferences = collect(NotificationCategory::configurable())
            ->mapWithKeys(fn (NotificationCategory $category) => [$category->value => (bool) ($this->notificationPreferences[$category->value] ?? true)])
            ->all();

        auth()->user()->update(['notification_preferences' => $preferences]);

        $this->dispatch('notify', title: __('messages.notification_preferences_saved'), type: 'success');
    }

    public function passwordRecentlyConfirmed(): bool
    {
        return time() - (int) session('auth.password_confirmed_at', 0) < (int) config('auth.password_timeout', 10800);
    }

    public function confirmPassword()
    {
        redirect()->setIntendedUrl(route('profile'));

        return $this->redirect(route('password.confirm'));
    }

    public function enableTwoFactor(EnableTwoFactorAuthentication $enable)
    {
        if (! $this->passwordRecentlyConfirmed()) {
            return $this->confirmPassword();
        }

        $enable(auth()->user());
        $this->showQrcode = true;
    }

    public function confirmTwoFactor(ConfirmTwoFactorAuthentication $confirm)
    {
        if (! $this->passwordRecentlyConfirmed()) {
            return $this->confirmPassword();
        }

        $this->validate([
            'twoFactorCode' => ['required', 'string', 'digits:6'],
        ]);

        try {
            $confirm(auth()->user(), $this->twoFactorCode);
        } catch (\Illuminate\Validation\ValidationException) {
            $this->addError('twoFactorCode', __('messages.2fa_invalid_code'));

            return;
        }

        $this->twoFactorCode = '';
        $this->dispatch('notify', title: __('messages.2fa_confirmed'), type: 'success');
    }

    public function regenerateRecoveryCodes(GenerateNewRecoveryCodes $generate)
    {
        if (! $this->passwordRecentlyConfirmed()) {
            return $this->confirmPassword();
        }

        $generate(auth()->user());
        $this->dispatch('notify', title: __('messages.recovery_codes_regenerated'), type: 'success');
    }

    public function disableTwoFactor(DisableTwoFactorAuthentication $disable)
    {
        if (! $this->passwordRecentlyConfirmed()) {
            return $this->confirmPassword();
        }

        $disable(auth()->user());
        $this->showQrcode = false;
        $this->dispatch('notify', title: __('messages.2fa_disabled'), type: 'warning');
    }
};

?>

@php
    $user = auth()->user();
    $confirmed = $this->passwordRecentlyConfirmed();
@endphp

<div class="space-y-6">
    {{-- Hero --}}
    <div class="card relative overflow-hidden p-4 sm:p-6">
        <div class="absolute -top-24 -right-24 w-72 h-72 rounded-full bg-linear-to-br from-core-primary/30 to-core-secondary/20 blur-3xl"></div>
        <div class="relative flex items-center gap-4 sm:gap-5">
            <div class="w-14 h-14 sm:w-16 sm:h-16 rounded-2xl bg-linear-to-br from-core-primary to-core-secondary text-white dark:text-zinc-950 text-lg sm:text-xl font-black flex items-center justify-center shadow-lg shadow-core-primary/30 shrink-0">
                {{ $user->initials() }}
            </div>
            <div class="flex-1 min-w-0">
                <h2 class="text-lg sm:text-2xl font-extrabold tracking-tight truncate">{{ $user->name }}</h2>
                <p class="text-xs sm:text-sm text-zinc-500 truncate">{{ $user->email }}</p>
                <div class="flex flex-wrap gap-1.5 mt-2">
                    @if ($user->two_factor_confirmed_at)
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 text-[11px] font-semibold">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                            {{ __('messages.2fa_enabled') }}
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-500/10 text-amber-600 dark:text-amber-400 text-[11px] font-semibold">{{ __('messages.2fa_recommended') }}</span>
                    @endif
                    <span class="hidden sm:inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-zinc-500/10 text-zinc-500 text-[11px] font-semibold">{{ __('messages.member_since', ['date' => $user->created_at?->isoFormat('LL')]) }}</span>
                </div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6 items-start">
        <div class="space-y-6">
            {{-- Profile --}}
            <section class="card p-6">
                <h3 class="text-base font-bold mb-1">{{ __('messages.profile_info') }}</h3>
                <p class="text-sm text-zinc-500 mb-5">{{ __('messages.profile_info_hint') }}</p>
                <form wire:submit="updateProfile" class="space-y-4">
                    <div class="grid sm:grid-cols-2 gap-4">
                        <div>
                            <label class="field-label" for="profile-name">{{ __('messages.display_name') }}</label>
                            <input id="profile-name" type="text" wire:model="name" autocomplete="name" class="field" />
                            @error('name') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="field-label" for="profile-locale">{{ __('messages.language_preferences') }}</label>
                            <select id="profile-locale" wire:model="locale" class="field cursor-pointer">
                                <option value="en">🇬🇧 English</option>
                                <option value="fr">🇫🇷 Français</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="field-label" for="profile-email">{{ __('messages.email') }}</label>
                        <input id="profile-email" type="email" wire:model="email" autocomplete="email" class="field" />
                        @error('email') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div class="pt-1">
                        <button type="submit" class="btn btn-primary">{{ __('messages.update') }}</button>
                    </div>
                </form>
            </section>

            {{-- Password --}}
            <section class="card p-6">
                <h3 class="text-base font-bold mb-1">{{ __('messages.change_password') }}</h3>
                <p class="text-sm text-zinc-500 mb-5">{{ __('messages.change_password_hint') }}</p>
                <form wire:submit="updatePassword" class="space-y-4">
                    <div>
                        <label class="field-label" for="current-password">{{ __('messages.current_password') }}</label>
                        <input id="current-password" type="password" wire:model="current_password" autocomplete="current-password" class="field" />
                        @error('current_password') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid sm:grid-cols-2 gap-4">
                        <div>
                            <label class="field-label" for="new-password">{{ __('messages.new_password') }}</label>
                            <input id="new-password" type="password" wire:model="password" autocomplete="new-password" class="field" />
                            @error('password') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="field-label" for="confirm-password">{{ __('messages.confirm_password') }}</label>
                            <input id="confirm-password" type="password" wire:model="password_confirmation" autocomplete="new-password" class="field" />
                        </div>
                    </div>
                    <div class="pt-1">
                        <button type="submit" class="btn btn-primary">{{ __('messages.change_password') }}</button>
                    </div>
                </form>
            </section>
        </div>

        <div class="space-y-6">
            {{-- Notifications --}}
            <section id="notifications" class="card p-6 scroll-mt-24" x-data="pushToggle">
                <div class="flex items-start justify-between gap-4 mb-5">
                    <div>
                        <h3 class="text-base font-bold mb-1">{{ __('messages.push_notifications') }}</h3>
                        <p class="text-sm text-zinc-500">{{ __('messages.push_notifications_hint') }}</p>
                    </div>
                    <span class="shrink-0 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold"
                          :class="subscribed ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400' : 'bg-zinc-500/10 text-zinc-500'">
                        <span class="w-1.5 h-1.5 rounded-full" :class="subscribed ? 'bg-emerald-500 animate-pulse' : 'bg-zinc-400'"></span>
                        <span x-text="subscribed ? @js(__('messages.push_active_device')) : @js(__('messages.push_inactive_device'))"></span>
                    </span>
                </div>

                <template x-if="!supported">
                    <p class="mb-5 p-3 rounded-xl bg-amber-500/10 text-amber-700 dark:text-amber-300 text-xs">{{ __('messages.push_unsupported') }}</p>
                </template>
                <template x-if="denied">
                    <p class="mb-5 p-3 rounded-xl bg-rose-500/10 text-rose-700 dark:text-rose-300 text-xs">{{ __('messages.push_denied') }}</p>
                </template>

                <div class="flex flex-wrap gap-2 mb-6">
                    <button type="button" @click="toggle()" :disabled="busy || !supported" class="btn" :class="subscribed ? 'btn-ghost' : 'btn-primary'">
                        <svg x-show="busy" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
                        <span x-text="subscribed ? @js(__('messages.push_disable')) : @js(__('messages.push_enable'))"></span>
                    </button>
                    <button type="button" x-show="subscribed" @click="test()" :disabled="busy" class="btn btn-ghost">{{ __('messages.push_send_test') }}</button>
                </div>

                <p class="text-[11px] font-bold uppercase tracking-[0.12em] text-zinc-400 mb-3">{{ __('messages.notification_categories') }}</p>
                <div class="space-y-1">
                    @foreach (NotificationCategory::configurable() as $category)
                        <label class="flex items-center gap-3 p-3 -mx-3 rounded-xl hover:bg-zinc-500/5 cursor-pointer transition">
                            <span class="w-9 h-9 rounded-xl bg-core-primary/10 text-core-primary flex items-center justify-center shrink-0">
                                <svg class="w-4.5 h-4.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $category->icon() }}"/></svg>
                            </span>
                            <span class="flex-1 min-w-0">
                                <span class="block text-sm font-semibold">{{ $category->label() }}</span>
                                <span class="block text-xs text-zinc-500">{{ $category->description() }}</span>
                            </span>
                            <span class="relative inline-flex shrink-0">
                                <input type="checkbox" wire:model.live="notificationPreferences.{{ $category->value }}" class="peer sr-only">
                                <span class="w-10 h-6 rounded-full bg-zinc-300 dark:bg-zinc-700 peer-checked:bg-core-primary transition-colors"></span>
                                <span class="absolute top-1 left-1 w-4 h-4 rounded-full bg-white shadow transition-transform peer-checked:translate-x-4"></span>
                            </span>
                        </label>
                    @endforeach
                </div>
            </section>

            {{-- Two-factor --}}
            <section class="card p-6">
                <h3 class="text-base font-bold mb-1">{{ __('messages.two_factor_auth') }}</h3>
                <p class="text-sm text-zinc-500 mb-5">{{ __('messages.two_factor_description') }}</p>

                @if (! $confirmed)
                    <div class="flex flex-col sm:flex-row sm:items-center gap-4 p-4 rounded-xl bg-zinc-500/5 border border-[var(--surface-border)]">
                        <svg class="w-8 h-8 text-core-primary shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                        <p class="flex-1 text-sm text-zinc-500">{{ __('messages.2fa_password_required') }}</p>
                        <button wire:click="confirmPassword" class="btn btn-primary shrink-0">{{ __('messages.confirm_password_title') }}</button>
                    </div>
                @elseif (! $user->two_factor_secret)
                    <button wire:click="enableTwoFactor" class="btn btn-primary">{{ __('messages.enable_2fa') }}</button>
                @elseif (! $user->two_factor_confirmed_at)
                    <div class="space-y-5">
                        <p class="text-sm text-amber-600 dark:text-amber-400 font-medium">{{ __('messages.2fa_not_confirmed') }}</p>
                        <div class="p-4 bg-white rounded-2xl inline-block shadow-sm">{!! $user->twoFactorQrCodeSvg() !!}</div>
                        <div class="max-w-sm">
                            <label class="field-label" for="twofactor-code">{{ __('messages.2fa_enter_code') }}</label>
                            <div class="flex gap-2">
                                <input id="twofactor-code" type="text" inputmode="numeric" maxlength="6" autocomplete="one-time-code" wire:model="twoFactorCode" placeholder="000000" class="field font-mono tracking-[0.4em] text-center" />
                                <button wire:click="confirmTwoFactor" class="btn btn-primary shrink-0">{{ __('messages.2fa_confirm_button') }}</button>
                            </div>
                            @error('twoFactorCode') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <button wire:click="disableTwoFactor" class="text-xs font-semibold text-zinc-500 hover:text-red-500 cursor-pointer">{{ __('messages.cancel') }}</button>
                    </div>
                @else
                    <div class="space-y-5">
                        @if ($showQrcode)
                            <div class="p-4 bg-white rounded-2xl inline-block shadow-sm">{!! $user->twoFactorQrCodeSvg() !!}</div>
                        @endif

                        <div>
                            <div class="flex items-center justify-between mb-2">
                                <p class="text-sm font-semibold">{{ __('messages.recovery_codes') }}</p>
                                <button wire:click="regenerateRecoveryCodes" class="text-xs font-semibold text-core-primary hover:underline cursor-pointer">{{ __('messages.regenerate') }}</button>
                            </div>
                            <div class="p-4 rounded-xl bg-zinc-500/5 border border-[var(--surface-border)] font-mono text-xs sm:text-sm text-zinc-600 dark:text-zinc-300 grid grid-cols-1 sm:grid-cols-2 gap-2">
                                @foreach ((array) $user->recoveryCodes() as $code)
                                    <div>{{ $code }}</div>
                                @endforeach
                            </div>
                            <p class="text-xs text-zinc-500 mt-2">{{ __('messages.recovery_codes_hint') }}</p>
                        </div>

                        <button wire:click="disableTwoFactor" wire:confirm="{{ __('messages.disable_2fa_confirm') }}" class="btn bg-red-500/10 text-red-600 dark:text-red-400 hover:bg-red-500/20">{{ __('messages.disable_2fa') }}</button>
                    </div>
                @endif
            </section>
        </div>
    </div>
</div>
