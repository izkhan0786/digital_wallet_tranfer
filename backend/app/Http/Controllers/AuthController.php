<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\User;
use App\Services\CaptchaService;
use App\Services\JwtService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function __construct(
        private readonly JwtService $jwtService,
        private readonly CaptchaService $captchaService
    ) {
    }

    public function captcha(): JsonResponse
    {
        return response()->json([
            'data' => $this->captchaService->generateChallenge(),
        ]);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $email = strtolower(trim($request->string('email')->toString()));
        $ip = (string) $request->ip();

        if ($this->captchaService->requiresCaptcha($email, $ip)) {
            $verified = $this->captchaService->verify(
                $request->input('captcha_id'),
                $request->input('captcha_answer')
            );

            if (! $verified) {
                return response()->json([
                    'message' => 'CAPTCHA verification is required or invalid.',
                    'captcha_required' => true,
                    'captcha' => $this->captchaService->generateChallenge(),
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        $user = User::query()->where('email', $email)->first();

        if (! $user || ! Hash::check($request->string('password')->toString(), $user->password)) {
            $attempts = $this->captchaService->recordFailedAttempt($email, $ip);
            $requiresCaptcha = $attempts >= 3;

            $payload = [
                'message' => 'Invalid email or password.',
                'captcha_required' => $requiresCaptcha,
            ];

            if ($requiresCaptcha) {
                $payload['captcha'] = $this->captchaService->generateChallenge();
            }

            return response()->json($payload, Response::HTTP_UNAUTHORIZED);
        }

        $this->captchaService->clearFailedAttempts($email, $ip);
        $tokenData = $this->jwtService->issueToken($user);

        return response()->json([
            'data' => [
                'token' => $tokenData['token'],
                'token_type' => $tokenData['token_type'],
                'expires_in' => $tokenData['expires_in'],
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                ],
            ],
        ]);
    }
}
