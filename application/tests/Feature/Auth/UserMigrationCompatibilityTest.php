<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

test('database migration allows nullable legacy name and enforces non-null first_name and last_name', function () {
    // Creating user with first_name and last_name only (legacy name omitted)
    $user = User::create([
        'first_name' => 'Alexander',
        'last_name'  => 'Hamilton',
        'email'      => 'alexander@example.com',
        'phone'      => '+15551234567',
        'password'   => bcrypt('password'),
    ]);

    expect($user->uuid)->not->toBeNull()
        ->and($user->referral_code)->not->toBeNull()
        ->and($user->name)->toBe('Alexander Hamilton');

    // Confirm database row directly
    $raw = DB::table('users')->where('id', $user->id)->first();
    expect($raw->first_name)->toBe('Alexander')
        ->and($raw->last_name)->toBe('Hamilton')
        ->and($raw->name)->toBe('Alexander Hamilton');
});

test('legacy registration payload with single name field correctly synchronizes across database columns', function () {
    $response = $this->post('/register', [
        'name'                  => 'Eleanor Roosevelt',
        'email'                 => 'eleanor@example.com',
        'password'              => 'SecurePassword123!',
        'password_confirmation' => 'SecurePassword123!',
    ]);

    $response->assertRedirect(route('dashboard', absolute: false));

    $user = User::where('email', 'eleanor@example.com')->first();
    expect($user)->not->toBeNull()
        ->and($user->first_name)->toBe('Eleanor')
        ->and($user->last_name)->toBe('Roosevelt')
        ->and($user->name)->toBe('Eleanor Roosevelt')
        ->and($user->uuid)->toBeString()
        ->and(Str::isUuid($user->uuid))->toBeTrue()
        ->and($user->referral_code)->toBeString()
        ->and(strlen($user->referral_code))->toBe(8);
});

test('legacy registration with single word name populates default fallback last_name', function () {
    $response = $this->post('/register', [
        'name'                  => 'Aristotle',
        'email'                 => 'aristotle@example.com',
        'password'              => 'SecurePassword123!',
        'password_confirmation' => 'SecurePassword123!',
    ]);

    $response->assertRedirect(route('dashboard', absolute: false));

    $user = User::where('email', 'aristotle@example.com')->first();
    expect($user->first_name)->toBe('Aristotle')
        ->and($user->last_name)->toBe('Member')
        ->and($user->name)->toBe('Aristotle Member');
});

test('updating first_name or last_name updates legacy name column atomically', function () {
    $user = User::factory()->create([
        'first_name' => 'John',
        'last_name'  => 'Doe',
    ]);

    expect($user->name)->toBe('John Doe');

    $user->update(['first_name' => 'Jonathan']);
    expect($user->fresh()->name)->toBe('Jonathan Doe');

    $user->update(['last_name' => 'Smith']);
    expect($user->fresh()->name)->toBe('Jonathan Smith');
});

test('updating legacy name column updates first_name and last_name atomically', function () {
    $user = User::factory()->create([
        'first_name' => 'Original',
        'last_name'  => 'Name',
    ]);

    $user->update(['name' => 'Ada Lovelace']);

    expect($user->fresh()->first_name)->toBe('Ada')
        ->and($user->fresh()->last_name)->toBe('Lovelace');
});
