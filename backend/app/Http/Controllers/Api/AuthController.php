<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->validated();
        $user = User::query()->whereRaw('LOWER(email) = ?', [$credentials['email']])->first();

        if (! Auth::guard('web')->attempt(['id' => $user?->id ?? 0, 'password' => $credentials['password']], false)) {
            return response()->json(['message' => 'The supplied credentials are invalid.'], 422);
        }

        $request->session()->regenerate();

        return $this->withPreference(response()->json(['data' => (new UserResource($request->user()))->resolve($request)]), $request);
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();
        try {
            $user = User::query()->create([
                'name' => $data['fullName'], 'username' => $data['username'], 'email' => $data['email'],
                'password' => Hash::make($data['password']), 'role' => 'student',
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['account' => 'An account with this email or username already exists.']);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return $this->withPreference(response()->json(['data' => (new UserResource($user))->resolve($request)], 201), $request, $data['foodPreference'] ?? 'regular');
    }

    public function current(Request $request): JsonResponse
    {
        return response()->json(['data' => (new UserResource($request->user()))->resolve($request)]);
    }

    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();
        try {
            if (array_key_exists('fullName', $data)) {
                $user->name = $data['fullName'];
            }
            if (array_key_exists('username', $data)) {
                $user->username = $data['username'];
            }
            if (array_key_exists('email', $data) && $user->email !== $data['email']) {
                $user->email = $data['email'];
                $user->email_verified_at = null;
            }
            $user->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['account' => 'An account with this email or username already exists.']);
        }

        return response()->json(['data' => (new UserResource($user->fresh()))->resolve($request)]);
    }

    private function withPreference(JsonResponse $response, Request $request, ?string $preference = null): JsonResponse
    {
        $value = $preference ?? $request->cookie('campus_finance_food_preference', 'regular');
        if (! in_array($value, ['regular', 'vegetarian', 'high-protein'], true)) {
            $value = 'regular';
        }

        return $response->cookie('campus_finance_food_preference', $value, 60 * 24 * 30, '/', null, $request->isSecure(), false, false, 'lax');
    }

    public function destroyProfile(Request $request): JsonResponse
    {
        $request->validate(['password' => ['required', 'string', 'current_password:web']]);
        try {
            DB::transaction(function () use ($request): void {
                $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
                // Never cascade-delete a wallet, even if its current balance is zero.
                abort_if($user->wallet()->lockForUpdate()->first() !== null ||
                    $user->invoices()->exists() || $user->foodOrders()->exists() ||
                    $user->mealSubscriptions()->exists() || $user->invoicePayments()->exists(),
                    409, 'Accounts with financial records must be retained. Contact an administrator.');
                $user->delete();
                DB::table('sessions')->where('user_id', $user->id)->delete();
            });
        } catch (QueryException $error) {
            // RESTRICT foreign keys also protect historical actor references and concurrent inserts.
            if ((string) $error->getCode() !== '23000') {
                throw $error;
            }
            abort(409, 'Accounts with financial records must be retained. Contact an administrator.');
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Profile deleted successfully.']);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Logged out successfully.']);
    }
}
