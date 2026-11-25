<?php

use App\Models\User;

test('updating first_name synchronizes name attribute and db', function () {
    $user = User::factory()->create([
        'first_name' => 'Initial',
        'last_name'  => 'Name',
    ]);

    expect($user->name)->toBe('Initial Name');

    $user->first_name = 'Alice';
    $user->save();

    expect($user->fresh()->name)->toBe('Alice Name')
        ->and($user->fresh()->first_name)->toBe('Alice')
        ->and($user->fresh()->last_name)->toBe('Name');
});

test('updating last_name synchronizes name attribute and db', function () {
    $user = User::factory()->create([
        'first_name' => 'Alice',
        'last_name'  => 'Name',
    ]);

    $user->last_name = 'Smith';
    $user->save();

    expect($user->fresh()->name)->toBe('Alice Smith')
        ->and($user->fresh()->first_name)->toBe('Alice')
        ->and($user->fresh()->last_name)->toBe('Smith');
});

test('simultaneous updates of both first and last name maintain consistency', function () {
    $user = User::factory()->create();

    $user->update([
        'first_name' => 'Bob',
        'last_name'  => 'Brown',
    ]);

    $fresh = $user->fresh();
    expect($fresh->first_name)->toBe('Bob')
        ->and($fresh->last_name)->toBe('Brown')
        ->and($fresh->name)->toBe('Bob Brown');
});

test('legacy name update splits into first_name and last_name accurately', function () {
    $user = User::factory()->create();

    $user->name = 'Charlie Green';
    $user->save();

    $fresh = $user->fresh();
    expect($fresh->first_name)->toBe('Charlie')
        ->and($fresh->last_name)->toBe('Green')
        ->and($fresh->name)->toBe('Charlie Green');
});

test('full name retrieval handles single-word names cleanly', function () {
    $user = User::factory()->create([
        'first_name' => 'Cher',
        'last_name'  => '',
    ]);

    expect($user->name)->toBe('Cher');
});
