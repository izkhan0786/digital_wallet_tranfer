<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class CaptchaService
{
    private const MAX_ATTEMPTS_BEFORE_CAPTCHA = 3;
    private const ATTEMPT_TTL_MINUTES = 15;
    private const CHALLENGE_TTL_MINUTES = 5;

    public function requiresCaptcha(string $email, string $ip): bool
    {
        return $this->getFailedAttempts($email, $ip) >= self::MAX_ATTEMPTS_BEFORE_CAPTCHA;
    }

    public function recordFailedAttempt(string $email, string $ip): int
    {
        $key = $this->attemptKey($email, $ip);
        $attempts = $this->getFailedAttempts($email, $ip) + 1;

        Cache::put($key, $attempts, now()->addMinutes(self::ATTEMPT_TTL_MINUTES));

        return $attempts;
    }

    public function clearFailedAttempts(string $email, string $ip): void
    {
        Cache::forget($this->attemptKey($email, $ip));
    }

    public function getFailedAttempts(string $email, string $ip): int
    {
        return (int) Cache::get($this->attemptKey($email, $ip), 0);
    }

    /**
     * @return array{captcha_id: string, question: string}
     */
    public function generateChallenge(): array
    {
        $a = random_int(1, 9);
        $b = random_int(1, 9);
        $captchaId = (string) Str::uuid();

        Cache::put(
            $this->challengeKey($captchaId),
            (string) ($a + $b),
            now()->addMinutes(self::CHALLENGE_TTL_MINUTES)
        );

        return [
            'captcha_id' => $captchaId,
            'question' => "What is {$a} + {$b}?",
        ];
    }

    public function verify(?string $captchaId, ?string $answer): bool
    {
        if (empty($captchaId) || $answer === null || trim($answer) === '') {
            return false;
        }

        $key = $this->challengeKey($captchaId);
        $expected = Cache::pull($key);

        if ($expected === null) {
            return false;
        }

        return hash_equals((string) $expected, trim((string) $answer));
    }

    private function attemptKey(string $email, string $ip): string
    {
        return 'login_failures:' . sha1(strtolower(trim($email)) . '|' . $ip);
    }

    private function challengeKey(string $captchaId): string
    {
        return 'captcha_challenge:' . $captchaId;
    }
}
