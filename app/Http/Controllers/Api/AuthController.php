<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\GuestIdentity;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'guest_token' => ['required', 'string'],
        ]);

        try {
            $result = DB::transaction(function () use ($data): array {
                $identity = GuestIdentity::query()
                    ->where('token_hash', hash('sha256', $data['guest_token']))
                    ->whereNull('claimed_at')
                    ->lockForUpdate()
                    ->firstOrFail();

                $user = User::create([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'password' => $data['password'],
                ]);

                Post::query()->where('guest_identity_id', $identity->id)->update(['user_id' => $user->id]);
                Comment::query()->where('guest_identity_id', $identity->id)->update(['user_id' => $user->id]);
                $identity->update([
                    'token_hash' => null,
                    'user_id' => $user->id,
                    'claimed_at' => now(),
                ]);

                return ['user' => $user, 'token' => $user->createToken('api')->plainTextToken];
            });
        } catch (ModelNotFoundException) {
            throw ValidationException::withMessages(['guest_token' => 'The guest token is invalid or has already been used.']);
        }

        return response()->json([
            'user' => $result['user']->only(['id', 'name', 'email']),
            'token' => $result['token'],
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()->where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'The provided credentials are invalid.']);
        }

        return response()->json([
            'user' => $user->only(['id', 'name', 'email']),
            'token' => $user->createToken('api')->plainTextToken,
        ]);
    }
}
