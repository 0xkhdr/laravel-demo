<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GuestIdentity extends Model
{
    use HasFactory;

    protected $fillable = [
        'token_hash',
        'user_id',
        'claimed_at',
    ];

    protected $hidden = ['token_hash'];
}
