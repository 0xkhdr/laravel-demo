<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guest_identities', function (Blueprint $table) {
            $table->id();
            $table->string('token_hash')->nullable()->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamps();
        });

        foreach (['posts', 'comments'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('guest_identity_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->index(['user_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        foreach (['comments', 'posts'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropForeign(['guest_identity_id']);
                $table->dropForeign(['user_id']);
                $table->dropIndex(['user_id', 'created_at']);
                $table->dropColumn(['guest_identity_id', 'user_id']);
            });
        }

        Schema::dropIfExists('guest_identities');
    }
};
