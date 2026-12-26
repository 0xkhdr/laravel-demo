<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\GuestIdentityController;
use App\Http\Controllers\Api\PostController;
use App\Http\Controllers\Api\UserController;
use App\Http\Middleware\ResolveContentIdentity;
use Illuminate\Support\Facades\Route;

Route::get('/posts', [PostController::class, 'index']);
Route::get('/posts/{post}', [PostController::class, 'show']);
Route::get('/feed', [PostController::class, 'index']);
Route::post('/guest-identities', [GuestIdentityController::class, 'store'])->middleware('throttle:guest-token');
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:account-auth');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:account-auth');
Route::post('/posts', [PostController::class, 'store'])->middleware(ResolveContentIdentity::class);
Route::post('/posts/{post}/comments', [PostController::class, 'storeComment'])->middleware(ResolveContentIdentity::class);

Route::get('/users', [UserController::class, 'index']);
Route::get('/users/{user}', [UserController::class, 'show']);
