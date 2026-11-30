<?php

test('the home page redirects to the dashboard', function () {
    $this->get(route('home'))->assertRedirect('/dashboard');
});

test('the offline page is publicly available for the service worker', function () {
    $this->get(route('offline'))->assertOk()->assertSee('CoreArr');
});

test('security headers are sent on every response', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});
