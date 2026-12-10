<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class DocuSignSandbox
{
    private const AUTH_URL = 'https://account-d.docusign.com';

    public function consentUrl(): string
    {
        return self::AUTH_URL.'/oauth/auth?'.http_build_query([
            'response_type' => 'code',
            'scope' => 'signature impersonation',
            'client_id' => $this->setting('integration_key'),
            'redirect_uri' => $this->setting('consent_redirect_uri'),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function verifyConnection(): void
    {
        $account = $this->setting('account_id');
        $response = Http::asForm()->acceptJson()->withoutRedirecting()->timeout(15)
            ->post(self::AUTH_URL.'/oauth/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $this->assertion(),
            ]);

        if ($response->json('error') === 'consent_required') {
            throw new RuntimeException('Consent required. Run docusign:sandbox-check --consent-url and approve as the configured sandbox user.');
        }

        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw new RuntimeException('Sandbox authentication failed. Check the integration key, user ID, and RSA key pair.');
        }

        $response = Http::withToken($token)->acceptJson()->withoutRedirecting()->timeout(15)
            ->get('https://demo.docusign.net/restapi/v2.1/accounts/'.rawurlencode($account));

        if (! $response->successful()) {
            throw new RuntimeException('Sandbox authentication succeeded, but the account could not be read. Check the account ID and user permissions.');
        }
    }

    private function assertion(): string
    {
        $now = time();
        $header = $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $claims = $this->base64Url(json_encode([
            'iss' => $this->setting('integration_key'),
            'sub' => $this->setting('user_id'),
            'aud' => 'account-d.docusign.com',
            'iat' => $now,
            'exp' => $now + 300,
            'scope' => 'signature impersonation',
        ], JSON_THROW_ON_ERROR));
        $unsigned = $header.'.'.$claims;
        $key = openssl_pkey_get_private(str_replace('\n', "\n", $this->setting('private_key')));

        if ($key === false || ! openssl_sign($unsigned, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The configured DocuSign RSA private key could not sign a sandbox assertion.');
        }

        return $unsigned.'.'.$this->base64Url($signature);
    }

    private function setting(string $name): string
    {
        $value = config('services.docusign_sandbox.'.$name);

        if (! is_string($value) || trim($value) === '') {
            throw new RuntimeException('Configure DOCUSIGN_'.strtoupper($name).' for PSC CRM staging.');
        }

        return trim($value);
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
