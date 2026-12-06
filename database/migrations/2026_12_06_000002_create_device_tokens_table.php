<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('device_id', 128);
            $table->string('device_name', 128)->nullable();
            $table->string('fcm_token', 512)->nullable();
            $table->string('platform', 20)->nullable();
            $table->string('app_version', 32)->nullable();
            $table->string('app', 20)->default('student')->index();
            $table->boolean('notifications_enabled')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['tokenable_type', 'tokenable_id', 'device_id', 'app'], 'device_tokens_owner_device_app_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_tokens');
    }
};
