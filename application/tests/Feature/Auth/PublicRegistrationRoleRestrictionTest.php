<?php

use App\Domains\Auth\Actions\RegisterUserAction;
use App\Domains\Auth\DTOs\RegisterUserDTO;
use App\Domains\Auth\Exceptions\InvalidRegistrationRoleException;

test('public investor registration succeeds and assigns investor role', function () {
    $response = $this->post('/register', [
        'first_name'            => 'John',
        'last_name'             => 'Doe',
        'email'                 => 'investor.role.test@example.com',
        'password'              => 'SecurePassword123!',
        'password_confirmation' => 'SecurePassword123!',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));

    $user = auth()->user();
    expect($user->hasRole('investor'))->toBeTrue();
});

test('public registration rejects privileged role injection through request payload', function () {
    $response = $this->post('/register', [
        'first_name'            => 'Hacker',
        'last_name'             => 'Privileged',
        'email'                 => 'hack.role@example.com',
        'password'              => 'SecurePassword123!',
        'password_confirmation' => 'SecurePassword123!',
        'role'                  => 'super_admin',
    ]);

    $response->assertSessionHasErrors(['role']);
    $this->assertGuest();
});

test('register user action programmatically throws exception when privileged role passed', function () {
    $action = app(RegisterUserAction::class);

    $dto = new RegisterUserDTO(
        firstName: 'Privileged',
        lastName: 'Attempt',
        email: 'privileged.attempt@example.com',
        password: 'Password123!',
        role: 'super_admin',
    );

    expect(fn () => $action->execute($dto))
        ->toThrow(InvalidRegistrationRoleException::class);
});
