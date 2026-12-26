<?php

use App\Models\Comment;
use App\Models\Post;

it('lists posts with pagination', function () {
    Post::factory()->count(12)->create();

    $this->getJson('/api/posts')
        ->assertOk()
        ->assertJsonCount(10, 'data')
        ->assertJsonPath('total', 12)
        ->assertJsonPath('per_page', 10);
});

it('shows a post with its comments', function () {
    $post = Post::factory()->create();
    $comment = Comment::factory()->for($post)->create();

    $this->getJson("/api/posts/{$post->id}")
        ->assertOk()
        ->assertJsonPath('id', $post->id)
        ->assertJsonPath('comments.0.id', $comment->id);
});

it('allows a guest to create a post', function () {
    $token = $this->postJson('/api/guest-identities')->assertCreated()->json('guest_token');

    $this->withHeader('X-Guest-Token', $token)->postJson('/api/posts', [
        'author_name' => 'Guest Writer',
        'title' => 'A first post',
        'body' => 'Post content',
    ])->assertCreated()
        ->assertJsonPath('author_name', 'Guest Writer')
        ->assertJsonPath('title', 'A first post');

    $this->assertDatabaseHas('posts', ['title' => 'A first post']);
});

it('allows a guest to comment on an existing post', function () {
    $token = $this->postJson('/api/guest-identities')->assertCreated()->json('guest_token');
    $post = Post::factory()->create();

    $this->withHeader('X-Guest-Token', $token)->postJson("/api/posts/{$post->id}/comments", [
        'author_name' => 'Guest Reader',
        'body' => 'A response',
    ])->assertCreated()
        ->assertJsonPath('post_id', $post->id)
        ->assertJsonPath('body', 'A response');

    $this->assertDatabaseHas('comments', [
        'post_id' => $post->id,
        'author_name' => 'Guest Reader',
    ]);
});

it('rejects invalid post and comment input', function () {
    $token = $this->postJson('/api/guest-identities')->assertCreated()->json('guest_token');

    $this->withHeader('X-Guest-Token', $token)->postJson('/api/posts', [])->assertUnprocessable()
        ->assertJsonValidationErrors(['author_name', 'title', 'body']);

    $post = Post::factory()->create();

    $this->withHeader('X-Guest-Token', $token)->postJson("/api/posts/{$post->id}/comments", [])->assertUnprocessable()
        ->assertJsonValidationErrors(['author_name', 'body']);
});

it('returns not found when commenting on a missing post', function () {
    $token = $this->postJson('/api/guest-identities')->assertCreated()->json('guest_token');

    $this->withHeader('X-Guest-Token', $token)->postJson('/api/posts/9999/comments', [
        'author_name' => 'Guest Reader',
        'body' => 'A response',
    ])->assertNotFound();
});
