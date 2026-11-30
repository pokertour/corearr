<?php

use App\Enums\PlayMethod;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('playback_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('session_key')->index();
            $table->string('source')->default('live');
            $table->string('user_name')->index();
            $table->string('item_id')->nullable();
            $table->string('item_name');
            $table->string('item_type')->default('Movie');
            $table->string('series_name')->nullable();
            $table->unsignedSmallInteger('season_number')->nullable();
            $table->unsignedSmallInteger('episode_number')->nullable();
            $table->string('client')->nullable();
            $table->string('device_name')->nullable();
            $table->string('play_method')->default(PlayMethod::DirectPlay->value);
            $table->boolean('is_paused')->default(false);
            $table->unsignedInteger('runtime_seconds')->default(0);
            $table->unsignedInteger('position_seconds')->default(0);
            $table->unsignedInteger('watched_seconds')->default(0);
            $table->timestamp('started_at')->index();
            $table->timestamp('last_seen_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('playback_sessions');
    }
};
