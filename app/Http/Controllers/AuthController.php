<?php

namespace App\Http\Controllers;

use App\Services\AuthService;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\DTO\Auth\RegisterDTO;
use App\DTO\Auth\LoginDTO;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
//AuthController

class AuthController extends Controller
{
    public function __construct(protected AuthService $auth) {}

    public function profile(Request $request)
    {
        return $this->profileResponse($request->user());
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'email' => [
                'sometimes',
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'current_password' => ['required_with:email,new_password', 'string', 'current_password:web'],
            'new_password' => ['sometimes', 'required', 'string', 'min:8', 'confirmed'],
            'avatar' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $previousAvatar = $user->avatar;
        if ($request->hasFile('avatar')) {
            $avatarPath = $request->file('avatar')->store('users/avatars', 'r2');
            if (!$avatarPath) {
                throw new \RuntimeException('Unable to store profile photo in R2.');
            }
            $user->avatar = $avatarPath;
        }
        if (array_key_exists('email', $data)) {
            $user->email = $data['email'];
        }
        if (array_key_exists('new_password', $data)) {
            $user->password = $data['new_password'];
        }
        $user->save();

        if (
            $previousAvatar
            && str_starts_with($previousAvatar, 'users/avatars/')
            && $previousAvatar !== $user->avatar
        ) {
            Storage::disk('public')->delete($previousAvatar);
            Storage::disk('r2')->delete($previousAvatar);
        }

        return $this->profileResponse($user->fresh());
    }

    public function sendPasswordResetLink(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $status = Password::sendResetLink($request->only('email'));
        if ($status === Password::RESET_THROTTLED) {
            return response()->json([
                'message' => 'Please wait before requesting another reset link.',
            ], 429);
        }

        return response()->json([
            'message' => 'If an account exists for this email, a password reset link has been sent.',
        ]);
    }

    public function resetPassword(Request $request)
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $status = Password::reset(
            [
                'email' => $data['email'],
                'password' => $data['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token' => $data['token'],
            ],
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                Event::dispatch(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return response()->json(['message' => 'Password reset successfully.']);
        }
        if ($status === Password::RESET_THROTTLED) {
            return response()->json([
                'message' => 'Please wait before trying this reset link again.',
            ], 429);
        }

        return response()->json([
            'message' => 'This password reset link is invalid or expired.',
        ], 422);
    }

    private function profileResponse(User $user)
    {
        $user->loadMissing('role.permissions');
        $user->setAttribute('permissions', $user->role?->permissions->pluck('slug')->values() ?? collect());
        $avatar = $user->avatar;
        $avatarUrl = null;
        if ($avatar) {
            $path = preg_replace('#^https?://[^/]+/(?:public/)?storage/#', '', $avatar);
            if (filter_var($path, FILTER_VALIDATE_URL)) {
                $avatarUrl = $path;
            } else {
                $path = ltrim((string) preg_replace('#^(?:public/)?storage/#', '', $path), '/');
                if (
                    str_starts_with($path, 'users/avatars/')
                    && Storage::disk('public')->exists($path)
                    && !Storage::disk('r2')->exists($path)
                ) {
                    $contents = Storage::disk('public')->get($path);
                    if ($contents === false || !Storage::disk('r2')->put($path, $contents)) {
                        throw new \RuntimeException('Unable to migrate profile photo to R2.');
                    }
                }

                $baseUrl = rtrim(
                    config('filesystems.disks.r2.url')
                        ?: env('R2_PUBLIC_URL', 'https://pub-8f3f766f3f35427da03f412a30e5df8b.r2.dev'),
                    '/'
                );
                $avatarUrl = "{$baseUrl}/{$path}";
            }
        }
        $user->setAttribute('avatar_url', $avatarUrl);

        return response()->json($user);
    }

    public function register(RegisterRequest $request)
    {
        $result = $this->auth->register(
            new RegisterDTO(
                $request->name,
                $request->email,
                $request->password
            )
        );

        return response()->json($result, 201);
    }

    public function login(LoginRequest $request)
    {
        $result = $this->auth->login(
            new LoginDTO(
                $request->email,
                $request->password
            )
        );

        if ($result['status'] === 'error') {
            return response()->json($result, 401);
        }

        return response()->json([
            'status' => 'success',
            'message' => $result['message'],
            'data' => $result['data'],
            'token' => $result['token'],
        ]);
    }

    //Logout
    public function logout(Request $request)
    {
        $accessToken = $request->user()?->currentAccessToken();
        if ($accessToken instanceof \Laravel\Sanctum\PersonalAccessToken) {
            $accessToken->delete();
        }

        if ($request->hasSession() && auth()->guard('web')->check()) {
            auth()->guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }


        return response()->json([
            'status'=>'success',
            'message'=>'Logged out successfully'
        ]);
    }


    //google
    public function redirectToGoogle()
    {
        return Socialite::driver('google')->stateless()->redirect();
    }

    public function handleGoogleCallback(Request $request)
    {
        try {
            $googleUser = Socialite::driver('google')->stateless()->user();

            $result = $this->auth->handleGoogleLogin($googleUser);

            if ($result['status'] !== 'success') {
                return redirect($this->getFrontendCallbackUrl('/login'));
            }

            $request->session()->regenerate();

            return redirect($this->getFrontendCallbackUrl('/auth/callback'));
        } catch (\Exception $e) {
            return redirect($this->getFrontendCallbackUrl('/login'));
        }
    }

    private function getFrontendCallbackUrl(string $path): string
    {
        $frontendUrl = env('FRONTEND_URL', 'http://localhost:5173');

        return rtrim($frontendUrl, '/') . $path;
    }
}
