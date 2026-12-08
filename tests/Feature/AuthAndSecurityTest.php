<?php

use App\Models\Certificate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('guest middleware redirects authenticated users away from auth pages', function () {
    $user = User::factory()->create(['username' => 'auth_user']);

    $this->actingAs($user)
        ->get(route('login'))
        ->assertRedirect();

    $this->actingAs($user)
        ->get(route('register'))
        ->assertRedirect();

    $this->actingAs($user)
        ->get(route('password.request'))
        ->assertRedirect();
});

test('login rate limiting blocks repeated failed attempts', function () {
    RateLimiter::clear('login:victim@example.com|127.0.0.1');

    User::factory()->create([
        'email' => 'victim@example.com',
        'username' => 'victim_user',
        'password' => Hash::make('secret123'),
    ]);

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        Livewire::test('auth.login')
            ->set('email', 'victim@example.com')
            ->set('password', 'wrong-password')
            ->call('login')
            ->assertHasErrors(['email']);
    }

    Livewire::test('auth.login')
        ->set('email', 'victim@example.com')
        ->set('password', 'secret123')
        ->call('login')
        ->assertHasErrors(['email']);

    expect(auth()->check())->toBeFalse();
});

test('password reset flow updates user password with valid token', function () {
    $user = User::factory()->create([
        'email' => 'reset@example.com',
        'username' => 'reset_user',
        'password' => Hash::make('oldpassword123'),
    ]);

    Livewire::test('auth.forgot-password')
        ->set('email', $user->email)
        ->call('sendResetLink')
        ->assertHasNoErrors()
        ->assertSet('email', '');

    $token = Password::broker()->createToken($user);

    Livewire::test('auth.reset-password', ['token' => $token])
        ->set('email', $user->email)
        ->set('password', 'newpassword123')
        ->set('password_confirmation', 'newpassword123')
        ->call('resetPassword')
        ->assertHasNoErrors()
        ->assertRedirect(route('login'));

    expect(Hash::check('newpassword123', $user->fresh()->password))->toBeTrue();
});

test('blocked users are hidden from public profile and certificate file streaming', function () {
    Storage::fake('public');

    $blockedUser = User::factory()->create([
        'username' => 'blocked_dev',
        'status' => 'blocked',
    ]);

    $filePath = "certificates/{$blockedUser->id}/sample.pdf";
    Storage::disk('public')->put($filePath, '%PDF-1.4 test');

    $certificate = Certificate::create([
        'user_id' => $blockedUser->id,
        'title' => 'Blocked Cert',
        'issuer' => 'TUT.EDU',
        'file' => $filePath,
        'issued_at' => now()->subDay(),
        'created_at' => now(),
    ]);

    $this->get(route('profile.show', ['username' => $blockedUser->username]))
        ->assertNotFound();

    $this->get(route('profile.certificates.file', [
        'username' => $blockedUser->username,
        'certificate' => $certificate->id,
    ]))->assertNotFound();
});

test('certificate file controller enforces ownership and nosniff header', function () {
    Storage::fake('public');

    $owner = User::factory()->create(['username' => 'cert_owner', 'status' => 'active']);
    $other = User::factory()->create(['username' => 'other_user', 'status' => 'active']);

    $filePath = "certificates/{$owner->id}/valid.pdf";
    Storage::disk('public')->put($filePath, '%PDF-1.4 valid');

    $certificate = Certificate::create([
        'user_id' => $owner->id,
        'title' => 'Laravel Cert',
        'issuer' => 'TUT.EDU',
        'file' => $filePath,
        'issued_at' => now()->subDay(),
        'created_at' => now(),
    ]);

    $this->get(route('profile.certificates.file', [
        'username' => $owner->username,
        'certificate' => $certificate->id,
    ]))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->get(route('profile.certificates.file', [
        'username' => $other->username,
        'certificate' => $certificate->id,
    ]))->assertNotFound();
});

test('non-numeric route parameters return 404 instead of 500 type error', function () {
    $admin = User::factory()->create(['role' => 'admin', 'username' => 'admin_route']);

    $this->get('/courses/not-a-number')->assertNotFound();

    $this->actingAs($admin)
        ->get('/admin/users/not-a-number')
        ->assertNotFound();
});
