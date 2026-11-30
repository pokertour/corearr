<x-layouts.guest :title="__('messages.reset_password')">
    <x-auth-card :title="__('messages.reset_password')" :subtitle="__('messages.reset_password_subtitle')">
        <form class="space-y-5" method="POST" action="{{ route('password.update') }}">
            @csrf
            <input type="hidden" name="token" value="{{ request()->route('token') }}">

            <div>
                <label for="email" class="field-label">{{ __('messages.email') }}</label>
                <input id="email" name="email" type="email" value="{{ old('email', request()->email) }}" required readonly class="field py-3 opacity-70 cursor-not-allowed">
                @error('email') <p class="text-xs text-red-500 mt-1.5">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="password" class="field-label">{{ __('messages.new_password') }}</label>
                <input id="password" name="password" type="password" required autofocus autocomplete="new-password" class="field py-3">
                @error('password') <p class="text-xs text-red-500 mt-1.5">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="password_confirmation" class="field-label">{{ __('messages.confirm_password') }}</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="field py-3">
            </div>

            <button type="submit" class="btn btn-primary w-full py-3">{{ __('messages.reset_password') }}</button>
        </form>
    </x-auth-card>
</x-layouts.guest>
