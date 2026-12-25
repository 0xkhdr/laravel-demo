<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Post;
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
        $post = Post::create($request->validate([
            'author_name' => ['required', 'string', 'max:100'],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string'],
        ]));

        return response()->json($post, 201);
    }

    public function storeComment(Request $request, Post $post): JsonResponse
    {
        $comment = $post->comments()->create($request->validate([
            'author_name' => ['required', 'string', 'max:100'],
            'body' => ['required', 'string'],
        ]));

        return response()->json($comment, 201);
    }
}
