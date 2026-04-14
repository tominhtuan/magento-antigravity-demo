<?php

declare(strict_types=1);

namespace Vendor\GoogleSso\Service;

use Magento\Framework\HTTP\Client\Curl;
use RuntimeException;

class GoogleOAuthService
{
    private const AUTH_ENDPOINT  = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';

    private const VALID_ISS = [
        'accounts.google.com',
        'https://accounts.google.com',
    ];

    public function __construct(
        private readonly Curl $curl
    ) {}

    public function buildAuthUrl(string $clientId, string $redirectUri, string $state): string
    {
        $params = http_build_query([
            'client_id'     => $clientId,
            'redirect_uri'  => $redirectUri,
            'response_type' => 'code',
            'scope'         => 'openid email profile',
            'state'         => $state,
            'access_type'   => 'online',
        ]);

        return self::AUTH_ENDPOINT . '?' . $params;
    }

    /**
     * Exchange authorization code for tokens.
     *
     * @return array{access_token: string, id_token: string, ...}
     * @throws RuntimeException
     */
    public function exchangeCode(
        string $code,
        string $clientId,
        string $clientSecret,
        string $redirectUri
    ): array {
        $this->curl->setTimeout(30);
        $this->curl->addHeader('Content-Type', 'application/x-www-form-urlencoded');
        $this->curl->post(self::TOKEN_ENDPOINT, http_build_query([
            'code'          => $code,
            'client_id'     => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri'  => $redirectUri,
            'grant_type'    => 'authorization_code',
        ]));

        $body     = $this->curl->getBody();
        $response = json_decode((string)$body, true);

        if (!is_array($response)) {
            throw new RuntimeException('Token endpoint returned non-JSON response.');
        }

        if (isset($response['error'])) {
            throw new RuntimeException(
                'Token exchange error: ' . ($response['error_description'] ?? $response['error'])
            );
        }

        if (empty($response['id_token'])) {
            throw new RuntimeException('Token response missing id_token.');
        }

        return $response;
    }

    /**
     * Base64url-decode JWT payload, validate iss / aud / exp, return claims.
     *
     * @throws RuntimeException
     */
    public function decodeAndValidateIdToken(string $idToken, string $clientId): array
    {
        $parts = explode('.', $idToken);
        if (count($parts) !== 3) {
            throw new RuntimeException('id_token does not have three JWT parts.');
        }

        $payload = $this->base64UrlDecode($parts[1]);

        if ($payload === '' || $payload === false) {
            throw new RuntimeException('Failed to base64url-decode id_token payload.');
        }

        $claims = json_decode($payload, true);

        if (!is_array($claims) || json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException(
                'Failed to JSON-decode id_token payload: ' . json_last_error_msg()
            );
        }

        // Validate iss
        if (!isset($claims['iss']) || !in_array($claims['iss'], self::VALID_ISS, true)) {
            throw new RuntimeException('id_token iss is invalid: ' . ($claims['iss'] ?? 'missing'));
        }

        // Validate aud — may be a string or array per OIDC spec
        $aud = $claims['aud'] ?? null;
        $audValues = is_array($aud) ? $aud : [$aud];
        if (!in_array($clientId, $audValues, true)) {
            throw new RuntimeException('id_token aud does not match configured client_id.');
        }

        // Validate exp
        if (empty($claims['exp']) || (int)$claims['exp'] < time()) {
            throw new RuntimeException('id_token has expired.');
        }

        return $claims;
    }

    private function base64UrlDecode(string $input): string
    {
        $remainder = strlen($input) % 4;
        if ($remainder !== 0) {
            $input .= str_repeat('=', 4 - $remainder);
        }

        return (string)base64_decode(strtr($input, '-_', '+/'));
    }
}
