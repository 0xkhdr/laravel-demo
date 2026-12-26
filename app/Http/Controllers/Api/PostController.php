<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GuestIdentity;
use App\Models\Post;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PostController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Post::query()->latest()->paginate(10));
    }

    public function show(Post $post): JsonResponse
    {
        return response()->json($post->load('comments'));
    }

    public function store(Request $request): JsonResponse
    {
        $identity = $request->attributes->get('content_identity');
        $data = $request->validate([
            'author_name' => [$identity instanceof GuestIdentity ? 'required' : 'sometimes', 'string', 'max:100'],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string'],
        ]);

        $post = Post::create([
            'author_name' => $identity instanceof User ? $identity->name : $data['author_name'],
            'title' => $data['title'],
            'body' => $data['body'],
            'guest_identity_id' => $identity instanceof GuestIdentity ? $identity->id : null,
            'user_id' => $identity instanceof User ? $identity->id : null,
        ]);

        return response()->json($post, 201);
    }

    public function storeComment(Request $request, Post $post): JsonResponse
    {
        $identity = $request->attributes->get('content_identity');
        $data = $request->validate([
            'author_name' => [$identity instanceof GuestIdentity ? 'required' : 'sometimes', 'string', 'max:100'],
            'body' => ['required', 'string'],
        ]);

        $comment = $post->comments()->create([
            'author_name' => $identity instanceof User ? $identity->name : $data['author_name'],
            'body' => $data['body'],
            'guest_identity_id' => $identity instanceof GuestIdentity ? $identity->id : null,
            'user_id' => $identity instanceof User ? $identity->id : null,
        ]);

        return response()->json($comment, 201);
    }
}
