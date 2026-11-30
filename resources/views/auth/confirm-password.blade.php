<x-layouts.guest :title="__('messages.confirm_password_title')">
    <x-auth-card :title="__('messages.confirm_password_title')" :subtitle="__('messages.confirm_password_subtitle')">
        <form class="space-y-5" method="POST" action="{{ route('password.confirm.store') }}">
            @csrf
            <div>
                <label for="password" class="field-label">{{ __('messages.password_label') }}</label>
                <input id="password" name="password" type="password" required autofocus autocomplete="current-password" class="field py-3">
                @error('password') <p class="text-xs text-red-500 mt-1.5">{{ $message }}</p> @enderror
            </div>

            <button type="submit" class="btn btn-primary w-full py-3">{{ __('messages.confirm') }}</button>

            <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('dashboard') }}" class="block text-center text-sm font-medium text-zinc-500 hover:text-core-primary transition">&larr; {{ __('messages.cancel') }}</a>
        </form>
    </x-auth-card>
</x-layouts.guest>
