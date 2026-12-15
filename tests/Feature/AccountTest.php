<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_validates_input_and_creates_a_member_with_a_hashed_password(): void
    {
        $this->from('/register')->post('/register', [
            'email' => 'bad',
            'password' => 'short',
        ])->assertRedirect('/register')->assertSessionHasErrors(['name', 'email', 'password']);

        $this->post('/register', [
            'name' => 'Mina Shaw', 'email' => 'MINA@example.test', 'role' => 'admin',
            'password' => 'ReaderPass123!', 'password_confirmation' => 'ReaderPass123!',
        ])->assertRedirect('/');

        $user = User::where('email', 'mina@example.test')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('user', $user->role);
        $this->assertTrue(Hash::check('ReaderPass123!', $user->password));
    }

    public function test_invalid_login_remember_me_and_logout(): void
    {
        $user = User::factory()->create();

        $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'incorrect'])
            ->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => true])
            ->assertRedirect('/')->assertCookie(auth()->guard()->getRecallerName())->assertSessionHas('study_motion', 'enter');
        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect('/')->assertSessionHas('success', 'Leaving the study — session closed');
        $this->assertGuest();
        $this->get('/user/dashboard')->assertRedirect('/login');
    }

    public function test_seeded_admin_and_member_routes_are_separate(): void
    {
        $this->seed(AdminSeeder::class);
        $this->seed(AdminSeeder::class);
        $this->assertDatabaseCount('users', 1);

        $this->post('/login', ['email' => 'admin@folio.test', 'password' => 'FolioDesk!2026'])
            ->assertRedirect('/');
        $this->get('/dashboard')->assertRedirect('/');
        $this->get('/user/books')->assertForbidden();
        $this->post('/logout')->assertRedirect('/');

        $this->actingAs(User::factory()->create());
        $this->get('/admin/dashboard')->assertForbidden();
        $this->post('/admin/books')->assertForbidden();
    }

    public function test_admin_can_deactivate_and_reactivate_a_member(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();
        $url = "/admin/users/{$user->id}";
        $this->actingAs($admin)->patch($url, ['is_active' => false])->assertSessionHas('success');
        $this->patch("/admin/users/{$admin->id}", ['is_active' => false])->assertForbidden();

        $this->actingAs($user->fresh())->get('/user/dashboard')->assertRedirect('/');
        $this->assertGuest();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');

        $this->actingAs($admin)->patch($url, ['is_active' => true])->assertSessionHas('success');
        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/');
    }

    public function test_password_broker_sends_reset_link_and_rejects_reused_token(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email])->assertSessionHas('success');

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        $details = [
            'email' => $user->email, 'token' => $token,
            'password' => 'NewReaderPass123!', 'password_confirmation' => 'NewReaderPass123!',
        ];
        $this->post('/reset-password', $details)->assertRedirect('/login');
        $this->assertTrue(Hash::check($details['password'], $user->fresh()->password));
        $this->from('/reset-password/example')->post('/reset-password', $details)->assertSessionHasErrors('email');
    }

    public function test_member_can_update_profile_and_must_confirm_current_password(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->patch('/user/profile', ['name' => 'New Name', 'role' => 'admin'])->assertSessionHas('success');
        $this->assertSame('New Name', $user->fresh()->name);
        $this->assertSame('user', $user->fresh()->role);

        $details = ['password' => 'AnotherPass123!', 'password_confirmation' => 'AnotherPass123!'];
        $this->patch('/user/profile/password', ['current_password' => 'incorrect'] + $details)->assertSessionHasErrors('current_password');
        $this->patch('/user/profile/password', ['current_password' => 'password'] + $details)->assertSessionHas('success');
        $this->assertTrue(Hash::check($details['password'], $user->fresh()->password));
    }
}
