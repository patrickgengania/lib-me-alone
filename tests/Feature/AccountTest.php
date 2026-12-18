<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\User;
use App\Rules\MailDomain;
use Database\Seeders\AdminSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_validates_input_and_creates_a_member_with_a_hashed_password(): void
    {
        Mail::fake();
        $this->partialMock(MailDomain::class)->shouldReceive('canReceiveMail')->with('example.test')->andReturn(true);
        $this->from('/register')->post('/register', [
            'email' => 'bad',
            'password' => 'short',
        ])->assertRedirect('/register')->assertSessionHasErrors(['name', 'email', 'password']);

        $this->post('/register', [
            'name' => 'Mina Shaw', 'email' => 'MINA@example.test', 'role' => 'admin',
            'password' => 'Abc1234!', 'password_confirmation' => 'Abc1234!',
        ])->assertRedirect('/profile')->assertSessionHas('study_motion', 'enter');

        $user = User::where('email', 'mina@example.test')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->email_verified_at);
        Mail::assertNothingSent();
        $this->assertSame('user', $user->role);
        $this->assertTrue(Hash::check('Abc1234!', $user->password));
        $this->get('/profile')->assertInertia(fn (Assert $page) => $page
            ->where('libraryCard.number', 'LBMA0001'));
    }

    public function test_registration_rejects_each_missing_password_requirement_and_a_mismatch(): void
    {
        $this->partialMock(MailDomain::class)->shouldReceive('canReceiveMail')->with('example.test')->andReturn(true);
        $details = ['name' => 'New Reader', 'email' => 'reader@example.test'];

        foreach (['Ab12!', 'reader12!', 'READER12!', 'Reader1!', 'Reader12?'] as $password) {
            $this->post('/register', $details + ['password' => $password, 'password_confirmation' => $password])
                ->assertSessionHasErrors('password');
        }

        $this->post('/register', $details + ['password' => 'Reader12!', 'password_confirmation' => 'Reader13!'])
            ->assertSessionHasErrors(['password_confirmation' => 'Passwords must match.']);
        $this->assertDatabaseEmpty('users');
    }

    public function test_incomplete_members_must_save_the_required_details_before_browsing(): void
    {
        $member = User::factory()->withPendingProfileSetup()->create();
        $book = Book::factory()->create();
        $this->post('/login', ['email' => $member->email, 'password' => 'password'])->assertRedirect('/profile');
        $this->get('/')->assertRedirect('/profile');
        $this->get('/user/dashboard')->assertRedirect('/profile');
        $this->post("/user/books/{$book->id}/borrow")->assertStatus(303)->assertRedirect('/profile');
        $this->get('/profile')->assertInertia(fn (Assert $page) => $page->component('Profile')
            ->where('setupRequired', true)->where('auth.user.id', $member->id));

        $this->from('/profile')->patch('/profile', ['name' => $member->name])
            ->assertRedirect('/profile')->assertSessionHasErrors(['display_name', 'phone']);

        $this->patch('/profile', ['name' => $member->name, 'display_name' => 'Library Reader', 'student_id' => 'S-123'])
            ->assertSessionHasErrors('phone');

        $this->patch('/profile', ['name' => $member->name, 'display_name' => 'Library Reader', 'phone' => '09171234567', 'id' => 9000])
            ->assertRedirect('/')->assertSessionHas('success', 'Profile setup complete.');
        $this->assertDatabaseHas('users', ['id' => $member->id, 'display_name' => 'Library Reader', 'phone' => '09171234567']);
        $this->actingAs($member->fresh())->get('/user/dashboard')->assertOk();
        $this->get('/profile')->assertInertia(fn (Assert $page) => $page
            ->where('setupRequired', false)->where('auth.user.id', $member->id));
    }

    public function test_members_can_defer_profile_setup_across_sign_ins(): void
    {
        $member = User::factory()->withPendingProfileSetup()->create();
        $this->post('/profile/defer-setup')->assertRedirect('/login');

        $this->actingAs($member)->post('/profile/defer-setup', ['user_id' => 9000])->assertRedirect('/');
        $this->assertNotNull($member->fresh()->profile_setup_deferred_at);
        $this->post('/logout')->assertRedirect('/login');
        $this->post('/login', ['email' => $member->email, 'password' => 'password'])->assertRedirect('/');
        $this->get('/user/dashboard')->assertOk();
        $this->get('/profile')->assertInertia(fn (Assert $page) => $page
            ->where('setupRequired', false)->where('auth.user.id', $member->id));
    }

    public function test_staff_can_find_a_member_by_their_permanent_id(): void
    {
        $admin = User::factory()->withPendingProfileSetup()->create(['role' => 'admin']);
        User::factory()->count(2)->create();
        $member = User::factory()->withPendingProfileSetup()->create();

        $this->actingAs($admin)->post('/profile/defer-setup')->assertForbidden();
        $this->get('/admin/users?q='.strtolower($member->libraryCardNumber()))
            ->assertInertia(fn (Assert $page) => $page->component('Users')
                ->has('users.data', 1)->where('users.data.0.id', $member->id)
                ->where('users.data.0.library_card_number', $member->libraryCardNumber()));
    }

    public function test_invalid_login_remember_me_and_logout(): void
    {
        Mail::fake();
        $user = User::factory()->create();

        $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'incorrect'])
            ->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->assertGuest();
        Mail::assertNothingSent();

        $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => true])
            ->assertRedirect('/')->assertCookie(auth()->guard()->getRecallerName())
            ->assertSessionHas('study_motion', 'enter')->assertSessionHas('success', "Welcome, {$user->name}");
        $this->assertAuthenticatedAs($user);
        Mail::assertNothingSent();

        $this->post('/logout')->assertRedirect('/login')
            ->assertSessionHas('success', 'See you again!')
            ->assertSessionHas('study_motion', 'exit');
        $this->assertGuest();
        $this->get('/user/dashboard')->assertRedirect('/login');
    }

    public function test_seeded_admin_and_member_routes_are_separate(): void
    {
        Mail::fake();
        $this->seed(AdminSeeder::class);
        $this->seed(AdminSeeder::class);
        $this->assertDatabaseCount('users', 1);

        $this->post('/login', ['email' => 'admin@folio.test', 'password' => 'FolioDesk!2026'])
            ->assertRedirect('/');
        $this->get('/dashboard')->assertRedirect('/');
        $this->get('/admin/dashboard')->assertOk();
        Mail::assertNothingSent();
        $this->get('/user/books')->assertForbidden();
        $this->post('/logout')->assertRedirect('/login');

        $this->actingAs(User::factory()->create());
        $this->get('/admin/dashboard')->assertForbidden();
        $this->post('/admin/books')->assertForbidden();
    }

    public function test_admin_can_deactivate_and_reactivate_a_member(): void
    {
        Mail::fake();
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
        $this->post('/reset-password', ['password' => 'ReaderPass1!', 'password_confirmation' => 'ReaderPass1!'] + $details)
            ->assertSessionHasErrors('password');
        $this->post('/reset-password', ['password_confirmation' => ''] + $details)
            ->assertSessionHasErrors('password_confirmation');
        $this->post('/reset-password', $details)->assertRedirect('/login');
        $this->assertTrue(Hash::check($details['password'], $user->fresh()->password));
        $this->from('/reset-password/example')->post('/reset-password', $details)->assertSessionHasErrors('email');
    }

    public function test_email_validation_rejects_undeliverable_domains_and_duplicate_addresses(): void
    {
        Mail::fake();
        $dns = $this->partialMock(MailDomain::class);
        $dns->shouldReceive('canReceiveMail')->with('no-mail.test')->andReturn(false);
        User::factory()->create(['email' => 'existing@example.test']);
        $data = ['name' => 'New Reader', 'password' => 'ReaderPass123!', 'password_confirmation' => 'ReaderPass123!'];

        $this->post('/register', $data + ['email' => 'reader@no-mail.test'])->assertSessionHasErrors('email');
        $this->post('/register', $data + ['email' => 'EXISTING@example.test'])->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 1);
        Mail::assertNothingSent();
    }

    public function test_email_changes_require_password_and_apply_without_an_email_code(): void
    {
        Mail::fake();
        $this->partialMock(MailDomain::class)->shouldReceive('canReceiveMail')->with('example.test')->andReturn(true);
        $user = User::factory()->create(['email' => 'current@example.test', 'role' => 'admin']);
        $oldResetToken = Password::createToken($user);
        $this->actingAs($user)->get('/profile')->assertInertia(fn (Assert $page) => $page->component('Profile'));
        $data = ['name' => $user->name, 'email' => 'next@example.test'];
        $this->patch('/profile', $data)->assertSessionHasErrors('current_password');
        $this->patch('/profile', $data + ['current_password' => 'password'])->assertSessionHas('success');

        $this->assertAuthenticatedAs($user);
        $this->assertSame('next@example.test', $user->fresh()->email);
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertFalse(Password::tokenExists($user, $oldResetToken));
        Mail::assertNothingSent();
    }

    public function test_profile_saves_private_fields_and_replaces_valid_avatars(): void
    {
        Storage::fake('avatars', ['url' => '/uploads/avatars']);
        $user = User::factory()->create(['student_id' => 'S-001']);
        $data = ['name' => 'New Name', 'display_name' => 'Reader', 'phone' => '+1 123 4567',
            'bio' => 'A reader.', 'favorite_genre' => 'Mystery'];

        $this->actingAs($user)->patch('/profile', $data + ['avatar' => UploadedFile::fake()->create('script.php', 1, 'text/plain')])
            ->assertSessionHasErrors('avatar');
        $this->patch('/profile', $data + ['avatar' => UploadedFile::fake()->image('portrait.png')->size(2049)])
            ->assertSessionHasErrors('avatar');
        $this->patch('/profile', $data + ['avatar' => UploadedFile::fake()->image('portrait.png'), 'student_id' => 'S-999'])->assertSessionHas('success');

        $this->assertDatabaseHas('users', ['id' => $user->id, ...$data, 'student_id' => 'S-001']);
        $original = $user->fresh()->avatar_url;
        Storage::disk('avatars')->assertExists(basename($original));
        $this->actingAs($user->fresh())->get('/profile')->assertInertia(fn (Assert $page) => $page->missing('profile.student_id')
            ->where('auth.user.avatar_url', $original)->missing('auth.user.phone')->missing('auth.user.bio'));

        $this->patch('/profile', $data + ['avatar' => UploadedFile::fake()->createWithContent('new.jpg', file_get_contents(public_path('images/study-covers/9780141439846.jpg')))])->assertSessionHas('success');
        Storage::disk('avatars')->assertMissing(basename($original));
        Storage::disk('avatars')->assertExists(basename($user->fresh()->avatar_url));
    }

    public function test_member_can_update_profile_and_must_confirm_current_password(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->patch('/user/profile', ['name' => 'New Name', 'role' => 'admin'])->assertSessionHas('success');
        $this->assertSame('New Name', $user->fresh()->name);
        $this->assertSame('user', $user->fresh()->role);

        $details = ['password' => 'AnotherPass123!', 'password_confirmation' => 'AnotherPass123!'];
        $this->patch('/user/profile/password', ['current_password' => 'incorrect'] + $details)->assertSessionHasErrors('current_password');
        $this->patch('/user/profile/password', ['current_password' => 'password', 'password' => 'AnotherPass1!', 'password_confirmation' => 'AnotherPass1!'])
            ->assertSessionHasErrors('password');
        $this->patch('/user/profile/password', ['current_password' => 'password', 'password_confirmation' => 'AnotherPass124!'] + $details)
            ->assertSessionHasErrors('password_confirmation');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
        $this->patch('/user/profile/password', ['current_password' => 'password'] + $details)->assertSessionHas('success');
        $this->assertTrue(Hash::check($details['password'], $user->fresh()->password));
    }
}
