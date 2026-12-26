<?php

use App\Models\Comment;
use App\Models\GuestIdentity;
use App\Models\Post;
use App\Models\User;

it('shows guest and user posts together in newest-first feed order', function () {
    $guest = GuestIdentity::create(['token_hash' => hash('sha256', 'feed-token')]);
    $user = User::factory()->create(['name' => 'User Author']);
    $guestPost = Post::factory()->create([
        'guest_identity_id' => $guest->id,
        'author_name' => 'Guest Author',
        'created_at' => now()->subDay(),
    ]);
    $userPost = Post::factory()->create([
        'user_id' => $user->id,
        'author_name' => $user->name,
        'created_at' => now(),
    ]);

    $this->getJson('/api/feed')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $userPost->id)
        ->assertJsonPath('data.0.author_name', 'User Author')
        ->assertJsonPath('data.1.id', $guestPost->id)
        ->assertJsonPath('data.1.author_name', 'Guest Author')
        ->assertJsonMissingPath('data.0.token_hash');
});

it('paginates the global feed', function () {
    Post::factory()->count(12)->create();

    $this->getJson('/api/feed')
        ->assertOk()
        ->assertJsonCount(10, 'data')
        ->assertJsonPath('total', 12)
        ->assertJsonPath('per_page', 10);
});

it('returns an empty streak for a user with no activity', function () {
    $user = User::factory()->create();

    $this->getJson("/api/users/{$user->id}")
        ->assertOk()
        ->assertJsonPath('current_streak_days', 0)
        ->assertJsonPath('last_active_date', null)
        ->assertJsonMissingPath('password');
});

it('counts consecutive distinct activity days and same-day actions once', function () {
    $user = User::factory()->create();
    $post = Post::factory()->create([
        'user_id' => $user->id,
        'created_at' => now()->startOfDay(),
    ]);
    Comment::factory()->create([
        'post_id' => $post->id,
        'user_id' => $user->id,
        'created_at' => now()->startOfDay()->addHours(2),
    ]);
    Post::factory()->create([
        'user_id' => $user->id,
        'created_at' => now()->subDay()->startOfDay()->addHours(12),
    ]);

    $this->getJson("/api/users/{$user->id}")
        ->assertOk()
        ->assertJsonPath('current_streak_days', 2)
        ->assertJsonPath('last_active_date', now()->toDateString());
});

it('ends the current streak after a missed day', function () {
    $user = User::factory()->create();
    Post::factory()->create(['user_id' => $user->id, 'created_at' => now()]);
    Post::factory()->create(['user_id' => $user->id, 'created_at' => now()->subDays(3)]);

    $this->getJson("/api/users/{$user->id}")
        ->assertOk()
        ->assertJsonPath('current_streak_days', 1)
        ->assertJsonPath('last_active_date', now()->toDateString());
});

it('continues guest activity streak after conversion', function () {
    $token = $this->postJson('/api/guest-identities')->assertCreated()->json('guest_token');
    $post = $this->withHeader('X-Guest-Token', $token)->postJson('/api/posts', [
        'author_name' => 'Guest Writer', 'title' => 'Guest activity', 'body' => 'Post body',
    ])->assertCreated()->json();
    $comment = $this->withHeader('X-Guest-Token', $token)->postJson("/api/posts/{$post['id']}/comments", [
        'author_name' => 'Guest Writer', 'body' => 'Comment body',
    ])->assertCreated()->json();

    Post::query()->whereKey($post['id'])->update(['created_at' => now()->subDay()]);
    Comment::query()->whereKey($comment['id'])->update(['created_at' => now()]);
    $userId = $this->postJson('/api/register', [
        'name' => 'Converted Guest',
        'email' => 'converted@example.com',
        'password' => 'correct-horse-1',
        'guest_token' => $token,
    ])->assertCreated()->json('user.id');

    $this->getJson("/api/users/{$userId}")
        ->assertOk()
        ->assertJsonPath('current_streak_days', 2)
        ->assertJsonPath('last_active_date', now()->toDateString());
});
