<?php

use App\Models\User;
use Illuminate\Support\Str;

test('integer id remains auto-incrementing primary key', function () {
    $user = User::factory()->create();

    expect($user->getKeyName())->toBe('id')
        ->and($user->getKeyType())->toBe('int')
        ->and($user->getIncrementing())->toBeTrue()
        ->and($user->id)->toBeInt();
});

test('uuid is automatically generated as valid rfc 4122 v4 string', function () {
    $user = User::factory()->create();

    expect($user->uuid)->not->toBeNull()
        ->and(Str::isUuid($user->uuid))->toBeTrue()
        // UUID v4 regex check (13th char is '4')
        ->and(preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $user->uuid))->toBe(1);
});

test('route model binding resolves using uuid instead of integer id', function () {
    $user = User::factory()->create();

    expect($user->getRouteKeyName())->toBe('uuid');

    $resolved = (new User)->resolveRouteBinding($user->uuid);
    expect($resolved)->not->toBeNull()
        ->and($resolved->id)->toBe($user->id);
});
