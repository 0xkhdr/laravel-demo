<?php

use App\Models\Comment;
use App\Models\GuestIdentity;
use App\Models\Post;
use App\Models\User;

it('issues a guest token and stores only its hash', function () {
    $response = $this->postJson('/api/guest-identities')->assertCreated();
    $token = $response->json('guest_token');

    expect($token)->toBeString()->toHaveLength(64);
    $identity = GuestIdentity::firstOrFail();
    expect($identity->token_hash)->toBe(hash('sha256', $token));
    $response->assertJsonMissing(['token_hash' => $identity->token_hash]);
});

it('links guest posts and comments to the guest identity', function () {
    $token = $this->postJson('/api/guest-identities')->assertCreated()->json('guest_token');

    $post = $this->withHeader('X-Guest-Token', $token)->postJson('/api/posts', [
        'author_name' => 'Guest Writer',
        'title' => 'A first post',
        'body' => 'Post content',
    ])->assertCreated()->json();

    $comment = $this->withHeader('X-Guest-Token', $token)->postJson("/api/posts/{$post['id']}/comments", [
        'author_name' => 'Guest Writer',
        'body' => 'A response',
    ])->assertCreated()->json();

    $identity = GuestIdentity::firstOrFail();
    expect($post['guest_identity_id'])->toBe($identity->id)
        ->and($comment['guest_identity_id'])->toBe($identity->id);
});

it('converts a guest and atomically claims token-linked content while preserving legacy content', function () {
    $legacyPost = Post::factory()->create();
    $legacyComment = Comment::factory()->for($legacyPost)->create();
    $token = $this->postJson('/api/guest-identities')->assertCreated()->json('guest_token');
    $identity = GuestIdentity::firstOrFail();

    $post = $this->withHeader('X-Guest-Token', $token)->postJson('/api/posts', [
        'author_name' => 'Guest Writer', 'title' => 'Claim me', 'body' => 'Body',
    ])->assertCreated()->json();
    $comment = $this->withHeader('X-Guest-Token', $token)->postJson("/api/posts/{$post['id']}/comments", [
        'author_name' => 'Guest Writer', 'body' => 'Comment',
    ])->assertCreated()->json();

    $response = $this->postJson('/api/register', [
        'name' => 'New User',
        'email' => 'new@example.com',
        'password' => 'correct-horse-1',
        'guest_token' => $token,
    ])->assertCreated();

    $userId = $response->json('user.id');
    expect($response->json('token'))->toBeString()->not->toBeEmpty();
    $response->assertJsonMissingPath('user.password');
    $this->assertDatabaseHas('posts', ['id' => $post['id'], 'user_id' => $userId, 'guest_identity_id' => $identity->id]);
    $this->assertDatabaseHas('comments', ['id' => $comment['id'], 'user_id' => $userId, 'guest_identity_id' => $identity->id]);
    $this->assertDatabaseHas('guest_identities', ['id' => $identity->id, 'user_id' => $userId, 'token_hash' => null]);
    $this->assertDatabaseHas('posts', ['id' => $legacyPost->id, 'user_id' => null, 'guest_identity_id' => null]);
    $this->assertDatabaseHas('comments', ['id' => $legacyComment->id, 'user_id' => null, 'guest_identity_id' => null]);
    $this->postJson('/api/register', [
        'name' => 'Other User', 'email' => 'other@example.com', 'password' => 'correct-horse-1', 'guest_token' => $token,
    ])->assertUnprocessable()->assertJsonValidationErrors('guest_token');
    $this->postJson('/api/register', [
        'name' => 'Other User', 'email' => 'third@example.com', 'password' => 'correct-horse-1', 'guest_token' => 'invalid-token',
    ])->assertUnprocessable()->assertJsonValidationErrors('guest_token');
});

it('allows users to log in and create posts and comments under their account', function () {
    $user = User::factory()->create(['name' => 'Account Writer', 'password' => 'correct-horse-1']);
    $token = $this->postJson('/api/login', [
        'email' => $user->email,
        'password' => 'correct-horse-1',
    ])->assertOk()->json('token');

    $post = $this->withToken($token)->postJson('/api/posts', [
        'title' => 'User post', 'body' => 'Body',
    ])->assertCreated()->assertJsonPath('author_name', 'Account Writer')->json();
    $comment = $this->withToken($token)->postJson("/api/posts/{$post['id']}/comments", [
        'body' => 'User comment',
    ])->assertCreated()->assertJsonPath('author_name', 'Account Writer')->json();

    expect($post['user_id'])->toBe($user->id)
        ->and($comment['user_id'])->toBe($user->id);
    $this->postJson('/api/login', ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertUnprocessable()->assertJsonValidationErrors('email');
});

it('does not claim guest content when registration fails', function () {
    $existing = User::factory()->create(['email' => 'taken@example.com']);
    $token = $this->postJson('/api/guest-identities')->assertCreated()->json('guest_token');
    $identity = GuestIdentity::firstOrFail();
    $post = $this->withHeader('X-Guest-Token', $token)->postJson('/api/posts', [
        'author_name' => 'Guest Writer', 'title' => 'Still guest-owned', 'body' => 'Body',
    ])->assertCreated()->json();

    $this->postJson('/api/register', [
        'name' => 'Other User',
        'email' => $existing->email,
        'password' => 'correct-horse-1',
        'guest_token' => $token,
    ])->assertUnprocessable()->assertJsonValidationErrors('email');

    $this->assertDatabaseHas('guest_identities', ['id' => $identity->id, 'token_hash' => hash('sha256', $token), 'claimed_at' => null]);
    $this->assertDatabaseHas('posts', ['id' => $post['id'], 'user_id' => null]);
});

it('rate limits guest identity issuance and account login', function () {
    config(['api.guest_token_rate_limit' => 2, 'api.account_auth_rate_limit' => 2]);

    $this->postJson('/api/guest-identities')->assertCreated();
    $this->postJson('/api/guest-identities')->assertCreated();
    $this->postJson('/api/guest-identities')->assertTooManyRequests();

    $payload = ['email' => 'missing@example.com', 'password' => 'wrong-password'];
    $this->postJson('/api/login', $payload)->assertUnprocessable();
    $this->postJson('/api/login', $payload)->assertUnprocessable();
    $this->postJson('/api/login', $payload)->assertTooManyRequests();
});
