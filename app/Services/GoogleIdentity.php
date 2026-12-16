<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class GoogleIdentity
{
    public const AUTHORIZATION_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public const CERTIFICATES_URL = 'https://www.googleapis.com/oauth2/v1/certs';

    public static function configured(): bool
    {
        return filled(config('services.google_identity.client_id'))
            && filled(config('services.google_identity.client_secret'));
    }

    /**
     * @param  array{state: string, nonce: string, verifier: string}  $flow
     */
    public function authorizationUrl(array $flow): string
    {
        return self::AUTHORIZATION_URL.'?'.http_build_query([
            'client_id' => config('services.google_identity.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $flow['state'],
            'nonce' => $flow['nonce'],
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $flow['verifier'], true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ], encoding_type: PHP_QUERY_RFC3986);
    }

    /**
     * @return array{subject: string, email: string, name: string}|null
     */
    public function identity(#[\SensitiveParameter] string $code, array $flow): ?array
    {
        $clientId = config('services.google_identity.client_id');
        try {
            $response = Http::asForm()->acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(10)
                ->post(self::TOKEN_URL, [
                    'client_id' => $clientId,
                    'client_secret' => config('services.google_identity.client_secret'),
                    'redirect_uri' => $this->redirectUri(),
                    'grant_type' => 'authorization_code',
                    'code' => $code,
                    'code_verifier' => $flow['verifier'],
                ]);
            $claims = $this->verifiedClaims($response->ok() ? $response->json('id_token') : null);
        } catch (ConnectionException) {
            return null;
        }

        if (! $claims || ! in_array($claims['iss'] ?? null, ['https://accounts.google.com', 'accounts.google.com'], true)
            || ($claims['aud'] ?? null) !== $clientId || (array_key_exists('azp', $claims) && $claims['azp'] !== $clientId)
            || ($claims['nonce'] ?? null) !== $flow['nonce'] || ! is_int($claims['exp'] ?? null)
            || $claims['exp'] <= now()->timestamp || ($claims['email_verified'] ?? null) !== true) {
            return null;
        }

        $subject = $claims['sub'] ?? null;
        $email = $claims['email'] ?? null;
        if (! is_string($subject) || ! preg_match('/\A[!-~]{1,255}\z/', $subject)
            || ! is_string($email) || strlen($email) > 254 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $name = is_string($claims['name'] ?? null) ? trim($claims['name']) : '';

        return [
            'subject' => hash('sha256', $subject),
            'email' => mb_strtolower($email),
            'name' => mb_substr($name !== '' ? $name : Str::before($email, '@'), 0, 120),
        ];
    }

    private function verifiedClaims(#[\SensitiveParameter] mixed $token): ?array
    {
        $parts = is_string($token) ? explode('.', $token) : [];
        if (count($parts) !== 3 || ! preg_match('/\A[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\z/', $token)) {
            return null;
        }

        [$header, $payload, $signature] = $parts;
        $metadata = json_decode($this->base64UrlDecode($header), true);
        if (! is_array($metadata) || ($metadata['alg'] ?? null) !== 'RS256' || ! is_string($metadata['kid'] ?? null)) {
            return null;
        }

        $certificates = Cache::remember('google-identity-certificates', now()->addMinutes(5), function () {
            $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(6)->get(self::CERTIFICATES_URL);

            return $response->ok() ? $response->json() : null;
        });
        $certificate = is_array($certificates) ? ($certificates[$metadata['kid']] ?? null) : null;
        $key = is_string($certificate) ? openssl_pkey_get_public($certificate) : false;
        if ($key === false || openssl_verify($header.'.'.$payload, $this->base64UrlDecode($signature), $key, OPENSSL_ALGO_SHA256) !== 1) {
            return null;
        }

        $claims = json_decode($this->base64UrlDecode($payload), true);

        return is_array($claims) ? $claims : null;
    }

    private function redirectUri(): string
    {
        return config('services.google_identity.redirect_uri') ?: rtrim(config('app.url'), '/').'/auth/google/callback';
    }

    private function base64UrlDecode(string $value): string
    {
        return base64_decode(strtr($value, '-_', '+/'), true) ?: '';
    }
}
