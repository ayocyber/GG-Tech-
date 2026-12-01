<?php

use App\Models\User;
use Filament\Auth\Pages\EditProfile;
use Illuminate\Support\Facades\Hash;

it('lets staff open their own profile to change their password', function () {
    $this->actingAs(User::factory()->create())
        ->get('/admin/profile')
        ->assertOk()
        ->assertSee('Password');
});

it('saves a new password from the profile page', function () {
    $user = User::factory()->create(['password' => 'old-password-123']);

    Livewire\Livewire::actingAs($user)
        ->test(EditProfile::class)
        ->fillForm([
            'password' => 'brand-new-password-456',
            'passwordConfirmation' => 'brand-new-password-456',
            'currentPassword' => 'old-password-123',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Hash::check('brand-new-password-456', $user->refresh()->password))->toBeTrue();
});
