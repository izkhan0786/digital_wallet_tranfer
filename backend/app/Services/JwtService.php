<?php

namespace App\Services;

use App\Models\User;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use RuntimeException;
use Throwable;

class JwtService
{
    public function issueToken(User $user): array
    {
        $now = time();
        $ttlSeconds = config('wallet.jwt.ttl_minutes', 60) * 60;
        $expiresAt = $now + $ttlSeconds;

        $payload = [
            'iss' => config('app.url'),
            'sub' => $user->id,
            'role' => $user->role,
            'iat' => $now,
            'exp' => $expiresAt,
        ];

        $token = JWT::encode(
            $payload,
            $this->secret(),
            config('wallet.jwt.algo', 'HS256')
        );

        return [
            'token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => $ttlSeconds,
        ];
    }

    /**
     * @return object{sub: int, role: string, iat: int, exp: int}
     */
    public function decodeToken(string $token): object
    {
        try {
            return JWT::decode(
                $token,
                new Key($this->secret(), config('wallet.jwt.algo', 'HS256'))
            );
        } catch (ExpiredException $e) {
            throw new RuntimeException('Token has expired.', 401, $e);
        } catch (Throwable $e) {
            throw new RuntimeException('Invalid authentication token.', 401, $e);
        }
    }

    private function secret(): string
    {
        $secret = (string) config('wallet.jwt.secret');

        if ($secret === '') {
            throw new RuntimeException('JWT secret is not configured.');
        }

        return $secret;
    }
}
