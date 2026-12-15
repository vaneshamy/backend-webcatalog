<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ForgotPasswordRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/**
 * Login admin dengan token Bearer Sanctum (disimpan frontend di localStorage).
 */
class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::query()->where('email', $request->string('email')->lower()->toString())->first();

        // Pesan sama untuk email tidak terdaftar maupun password salah, agar tidak membocorkan akun.
        if (! $user || ! Hash::check($request->string('password')->toString(), $user->password)) {
            throw ValidationException::withMessages(['email' => 'Email atau password salah.']);
        }

        // "Ingat perangkat ini": token berlaku 30 hari; tanpa itu hanya 12 jam.
        $expiresAt = $request->boolean('remember') ? now()->addDays(30) : now()->addHours(12);

        return response()->json([
            'token' => $user->createToken('admin-dashboard', ['*'], $expiresAt)->plainTextToken,
            'user' => new UserResource($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Berhasil logout.']);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    /**
     * Kirim link reset kata sandi ke email admin.
     * Respons selalu sama agar tidak membocorkan email mana yang terdaftar.
     */
    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        Password::sendResetLink($request->only('email'));

        return response()->json([
            'message' => 'Jika email terdaftar, link untuk mengatur ulang kata sandi telah dikirim.',
        ]);
    }

    /**
     * Atur kata sandi baru dari link reset, lalu cabut semua token login lama.
     */
    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password): void {
                $user->forceFill(['password' => $password])->save();
                $user->tokens()->delete();
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'token' => 'Link reset tidak valid atau sudah kedaluwarsa. Silakan minta link baru.',
            ]);
        }

        return response()->json(['message' => 'Kata sandi berhasil diubah. Silakan login.']);
    }
}
