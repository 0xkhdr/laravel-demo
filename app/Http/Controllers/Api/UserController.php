<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return UserResource::collection(User::query()->latest()->paginate(10));
    }

    public function show(User $user): JsonResponse
    {
        $timezone = config('app.timezone');
        $days = Post::query()->where('user_id', $user->id)->selectRaw('DATE(created_at) as activity_date')
            ->union(Comment::query()->where('user_id', $user->id)->selectRaw('DATE(created_at) as activity_date'))
            ->orderByDesc('activity_date')
            ->pluck('activity_date');
        $lastActiveDate = $days->first();
        $currentStreak = 0;

        if ($lastActiveDate) {
            $lastActivity = Carbon::parse($lastActiveDate, $timezone);
            $today = today($timezone);

            if ($lastActivity->lte($today) && $lastActivity->gte($today->copy()->subDay())) {
                $expectedDate = $lastActivity->copy();

                foreach ($days as $day) {
                    if (Carbon::parse($day, $timezone)->toDateString() !== $expectedDate->toDateString()) {
                        break;
                    }

                    $currentStreak++;
                    $expectedDate->subDay();
                }
            }
        }

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'created_at' => $user->created_at,
            'current_streak_days' => $currentStreak,
            'last_active_date' => $lastActiveDate,
        ]);
    }
}
