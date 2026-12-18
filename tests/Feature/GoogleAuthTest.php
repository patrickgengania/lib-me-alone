<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\GoogleIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_google_sign_in_waits_for_configuration(): void
    {
        config(['services.google_identity.client_id' => null, 'services.google_identity.client_secret' => null]);
        Http::preventStrayRequests();

        $this->get('/auth/google')->assertRedirect('/login')->assertSessionHas('error');
        $this->assertGuest();
        Http::assertNothingSent();
    }

    public function test_google_sign_in_validates_the_exchange_and_creates_a_member(): void
    {
        $this->configureGoogle();
        $start = $this->get('/auth/google')->assertRedirect();
        parse_str(parse_url($start->headers->get('Location'), PHP_URL_QUERY), $parameters);
        $this->assertStringStartsWith(GoogleIdentity::AUTHORIZATION_URL.'?', $start->headers->get('Location'));
        $this->assertSame('S256', $parameters['code_challenge_method']);
        $this->assertSame('http://127.0.0.1:8000/auth/google/callback', $parameters['redirect_uri']);
        $this->fakeGoogle(['nonce' => $parameters['nonce']]);

        $this->get('/auth/google/callback?'.http_build_query(['state' => $parameters['state'], 'code' => 'test-code']))
            ->assertRedirect('/profile')->assertSessionHas('success', 'Welcome, Google Reader')->assertSessionMissing('google_oauth');

        $this->assertAuthenticatedAs(User::sole());
        $this->assertDatabaseHas('users', ['email' => 'reader@gmail.com', 'role' => 'user', 'google_subject' => hash('sha256', 'google-id')]);
        Http::assertSent(fn (Request $request) => $request->url() === GoogleIdentity::TOKEN_URL
            && $request['code'] === 'test-code' && $request['client_id'] === 'test-google-client'
            && $this->encode(hash('sha256', $request['code_verifier'], true)) === $parameters['code_challenge']);
    }

    public function test_invalid_state_rejects_the_callback_before_the_exchange(): void
    {
        $this->configureGoogle();
        Http::preventStrayRequests();
        $this->get('/auth/google')->assertRedirect();

        $this->get('/auth/google/callback?state=invalid&code=test-code')->assertRedirect('/login')
            ->assertSessionHas('error')->assertSessionMissing('google_oauth');

        $this->assertGuest();
        Http::assertNothingSent();
    }

    #[TestWith(['aud', 'another-client'])]
    #[TestWith(['nonce', 'different-nonce'])]
    #[TestWith(['email_verified', false])]
    #[TestWith(['iss', 'https://unknown.example'])]
    #[TestWith(['exp', 1])]
    public function test_a_signed_token_with_an_invalid_claim_cannot_sign_in(string $claim, mixed $value): void
    {
        $this->configureGoogle();
        $this->fakeGoogle([$claim => $value]);
        $this->finishGoogleSignIn()->assertRedirect('/login')->assertSessionHas('error');

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_a_token_with_an_invalid_signature_cannot_sign_in(): void
    {
        $this->configureGoogle();
        $this->fakeGoogle(invalidSignature: true);
        $this->finishGoogleSignIn()->assertRedirect('/login')->assertSessionHas('error');

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_existing_email_accounts_require_explicit_linking_and_keep_their_role(): void
    {
        $this->configureGoogle();
        $user = User::factory()->create(['email' => 'reader@gmail.com', 'role' => 'admin']);
        $this->fakeGoogle();
        $this->finishGoogleSignIn()->assertRedirect('/login')->assertSessionHas('error');
        $this->assertGuest();
        $this->assertNull($user->fresh()->google_subject);

        $this->actingAs($user)->post('/profile/google')->assertRedirect();
        $this->finishGoogleSignIn($user->id)->assertRedirect('/profile')->assertSessionHas('success');
        $this->post('/logout')->assertRedirect('/login');

        $this->finishGoogleSignIn()->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('users', 1);
        $this->assertSame('admin', $user->fresh()->role);
    }

    public function test_linking_a_different_email_leaves_the_account_unlinked(): void
    {
        $this->configureGoogle();
        $this->fakeGoogle();
        $user = User::factory()->create(['email' => 'another@example.test']);
        $this->actingAs($user);
        $this->finishGoogleSignIn($user->id)->assertRedirect('/profile')->assertSessionHas('error');

        $this->assertNull($user->fresh()->google_subject);
    }

    public function test_google_cannot_sign_in_to_a_suspended_account(): void
    {
        $this->configureGoogle();
        $this->fakeGoogle();
        User::factory()->create(['google_subject' => hash('sha256', 'google-id'), 'is_active' => false]);

        $this->finishGoogleSignIn()->assertRedirect('/login')->assertSessionHas('error');
        $this->assertGuest();
    }

    private function configureGoogle(): void
    {
        config([
            'services.google_identity.client_id' => 'test-google-client',
            'services.google_identity.client_secret' => 'test-google-secret',
            'services.google_identity.redirect_uri' => 'http://127.0.0.1:8000/auth/google/callback',
        ]);
    }

    private function fakeGoogle(array $claims = [], bool $invalidSignature = false): void
    {
        Http::preventStrayRequests();
        $configFile = tempnam(sys_get_temp_dir(), 'lma-openssl-');
        try {
            $key = openssl_pkey_new(['config' => $configFile, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        } finally {
            unlink($configFile);
        }
        $this->assertInstanceOf(\OpenSSLAsymmetricKey::class, $key);
        $publicKey = openssl_pkey_get_details($key)['key'];
        $claims += [
            'iss' => 'https://accounts.google.com',
            'aud' => 'test-google-client',
            'nonce' => 'test-nonce',
            'exp' => now()->addHour()->timestamp,
            'sub' => 'google-id',
            'email' => 'reader@gmail.com',
            'email_verified' => true,
            'name' => 'Google Reader',
        ];
        $header = $this->encode(json_encode(['alg' => 'RS256', 'kid' => 'test-key'], JSON_THROW_ON_ERROR));
        $payload = $this->encode(json_encode($claims, JSON_THROW_ON_ERROR));
        $data = $header.'.'.$payload;
        openssl_sign($data, $signature, $key, OPENSSL_ALGO_SHA256);

        Http::fake([
            GoogleIdentity::TOKEN_URL => Http::response(['id_token' => $data.'.'.$this->encode($invalidSignature ? 'bad-signature' : $signature)]),
            GoogleIdentity::CERTIFICATES_URL => Http::response(['test-key' => $publicKey]),
        ]);
    }

    private function finishGoogleSignIn(?int $userId = null): TestResponse
    {
        return $this->withSession(['google_oauth' => [
            'state' => 'test-state', 'nonce' => 'test-nonce', 'verifier' => 'test-verifier',
            'started_at' => now()->timestamp, 'user_id' => $userId,
        ]])->get('/auth/google/callback?state=test-state&code=test-code');
    }

    private function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
