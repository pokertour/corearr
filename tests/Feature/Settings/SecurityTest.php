<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

test('password can be updated', function () {
    $user = User::factory()->create(['password' => Hash::make('password')]);
    $this->actingAs($user);

    Livewire::test('profile')
        ->set('current_password', 'password')
        ->set('password', 'new-password-123')
        ->set('password_confirmation', 'new-password-123')
        ->call('updatePassword')
        ->assertHasNoErrors();

    expect(Hash::check('new-password-123', $user->refresh()->password))->toBeTrue();
});

test('correct password must be provided to update password', function () {
    $user = User::factory()->create(['password' => Hash::make('password')]);
    $this->actingAs($user);

    Livewire::test('profile')
        ->set('current_password', 'wrong-password')
        ->set('password', 'new-password-123')
        ->set('password_confirmation', 'new-password-123')
        ->call('updatePassword')
        ->assertHasErrors(['current_password']);
});

test('enabling two factor requires a recent password confirmation', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test('profile')
        ->call('enableTwoFactor')
        ->assertRedirect(route('password.confirm'));

    expect($user->refresh()->two_factor_secret)->toBeNull();
});

test('two factor can be enabled once the password is confirmed', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

    Livewire::test('profile')
        ->call('enableTwoFactor')
        ->assertNoRedirect();

    expect($user->refresh()->two_factor_secret)->not->toBeNull();
});

test('disabling two factor requires a recent password confirmation', function () {
    $user = User::factory()->withTwoFactor()->create();
    $this->actingAs($user);

    Livewire::test('profile')
        ->call('disableTwoFactor')
        ->assertRedirect(route('password.confirm'));

    expect($user->refresh()->two_factor_secret)->not->toBeNull();
});

test('recovery codes are hidden until the password is confirmed', function () {
    $user = User::factory()->withTwoFactor()->create();
    $codes = $user->recoveryCodes();

    $this->actingAs($user)
        ->get(route('profile'))
        ->assertOk()
        ->assertDontSee($codes[0]);

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('profile'))
        ->assertSee($codes[0]);
});
