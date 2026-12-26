<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GuestIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class GuestIdentityController extends Controller
{
    public function store(): JsonResponse
    {
        $token = Str::random(64);

        GuestIdentity::create(['token_hash' => hash('sha256', $token)]);

        return response()->json(['guest_token' => $token], 201);
    }
}
