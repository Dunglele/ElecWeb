<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_oauth_identities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('provider', 40);
            $table->string('project_id', 120);
            $table->string('provider_uid', 128);
            $table->string('provider_subject', 128)->nullable();
            $table->string('email', 255);
            $table->boolean('email_verified')->default(false);
            $table->string('display_name', 180)->nullable();
            $table->string('avatar_url', 500)->nullable();
            $table->timestamp('linked_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'project_id', 'provider_uid'], 'uoi_provider_project_uid_unique');
            $table->unique(['user_id', 'provider', 'project_id'], 'uoi_user_provider_project_unique');
            $table->index(['email', 'provider'], 'uoi_email_provider_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_oauth_identities');
    }
};
