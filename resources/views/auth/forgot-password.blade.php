<x-layouts.guest :title="__('messages.forgot_password_title')">
    <x-auth-card :title="__('messages.forgot_password_title')" :subtitle="__('messages.forgot_password_subtitle')">
        <form class="space-y-5" method="POST" action="{{ route('password.email') }}">
            @csrf
            <div>
                <label for="email" class="field-label">{{ __('messages.email') }}</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required autofocus class="field py-3" placeholder="admin@corearr.local">
                @error('email') <p class="text-xs text-red-500 mt-1.5">{{ $message }}</p> @enderror
            </div>

            <button type="submit" class="btn btn-primary w-full py-3">{{ __('messages.send_reset_link') }}</button>

            <a href="{{ route('login') }}" wire:navigate class="block text-center text-sm font-medium text-zinc-500 hover:text-core-primary transition">&larr; {{ __('messages.back_to_login') }}</a>
        </form>
    </x-auth-card>
</x-layouts.guest>
