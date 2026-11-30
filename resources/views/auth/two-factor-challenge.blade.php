<x-layouts.guest :title="__('messages.two_factor_auth')">
    <x-auth-card :title="__('messages.two_factor_auth')" x-data="{ recovery: {{ $errors->has('recovery_code') ? 'true' : 'false' }} }">
        <p class="-mt-4 mb-6 text-center text-sm text-zinc-500" x-show="! recovery">{{ __('messages.2fa_enter_code') }}</p>
        <p class="-mt-4 mb-6 text-center text-sm text-zinc-500" x-show="recovery" x-cloak>{{ __('messages.2fa_enter_recovery') }}</p>

        <form class="space-y-5" method="POST" action="{{ route('two-factor.login.store') }}">
            @csrf
            <div x-show="! recovery">
                <label for="code" class="sr-only">Code</label>
                <input x-ref="code" id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="6" autofocus autocomplete="one-time-code"
                       class="field py-4 text-center text-2xl font-mono tracking-[0.6em]" placeholder="000000">
                @error('code') <p class="text-xs text-red-500 mt-1.5 text-center">{{ $message }}</p> @enderror
            </div>
            <div x-show="recovery" x-cloak>
                <label for="recovery_code" class="sr-only">{{ __('messages.recovery_codes') }}</label>
                <input x-ref="recovery_code" id="recovery_code" name="recovery_code" type="text" autocomplete="one-time-code" class="field py-3 text-center font-mono" placeholder="abcdef1234-abcdef1234">
                @error('recovery_code') <p class="text-xs text-red-500 mt-1.5 text-center">{{ $message }}</p> @enderror
            </div>

            <button type="submit" class="btn btn-primary w-full py-3">{{ __('messages.login_button') }}</button>

            <div class="text-center">
                <button type="button" class="text-sm font-medium text-zinc-500 hover:text-core-primary cursor-pointer transition"
                        x-show="! recovery" x-on:click="recovery = true; $nextTick(() => $refs.recovery_code.focus())">
                    {{ __('messages.2fa_recovery_toggle') }}
                </button>
                <button type="button" class="text-sm font-medium text-zinc-500 hover:text-core-primary cursor-pointer transition"
                        x-show="recovery" x-cloak x-on:click="recovery = false; $nextTick(() => $refs.code.focus())">
                    {{ __('messages.2fa_totp_toggle') }}
                </button>
            </div>
        </form>
    </x-auth-card>
</x-layouts.guest>
