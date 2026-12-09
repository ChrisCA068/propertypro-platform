<?php

use App\Domains\Auth\Enums\AccountStatus;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('user can upload replace and delete profile picture while invalid files are rejected', function () {
    Storage::fake('public');

    $user = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $user->assignRole('investor');

    // Invalid file type rejected
    $this->actingAs($user)
        ->post(route('profile.avatar.update'), [
            'avatar' => UploadedFile::fake()->create('script.php', 50, 'application/x-php'),
        ])
        ->assertSessionHasErrors('avatar');

    // Valid JPEG upload
    $firstFile = UploadedFile::fake()->image('avatar1.jpg', 200, 200);
    $this->actingAs($user)
        ->post(route('profile.avatar.update'), ['avatar' => $firstFile])
        ->assertRedirect(route('profile.edit'));

    $firstPath = $user->fresh()->avatar_path;
    expect($firstPath)->not->toBeNull();
    Storage::disk('public')->assertExists($firstPath);

    // Replace with PNG
    $secondFile = UploadedFile::fake()->image('avatar2.png', 200, 200);
    $this->actingAs($user)
        ->post(route('profile.avatar.update'), ['avatar' => $secondFile])
        ->assertRedirect(route('profile.edit'));

    $secondPath = $user->fresh()->avatar_path;
    expect($secondPath)->not->toBe($firstPath);
    Storage::disk('public')->assertMissing($firstPath);
    Storage::disk('public')->assertExists($secondPath);

    // Delete avatar
    $this->actingAs($user)
        ->delete(route('profile.avatar.destroy'))
        ->assertRedirect(route('profile.edit'));

    expect($user->fresh()->avatar_path)->toBeNull();
    Storage::disk('public')->assertMissing($secondPath);
});
