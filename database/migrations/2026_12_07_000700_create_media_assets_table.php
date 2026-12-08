<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('media_assets')) {
            return;
        }

        Schema::create('media_assets', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32)->default('cloudinary')->index(); // cloudinary | local
            $table->string('scope', 48)->index(); // product_image | cms_banner_desktop | cms_banner_mobile | cms_article_image
            $table->string('public_id', 255)->nullable();
            $table->string('asset_id', 128)->nullable();
            $table->string('version', 64)->nullable();
            $table->string('secure_url', 500);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedInteger('bytes')->nullable();
            $table->string('format', 32)->nullable();
            $table->string('mime_type', 64)->nullable();
            $table->char('sha256', 64)->nullable()->index();
            $table->string('idempotency_key', 128)->nullable()->unique();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('metadata_json')->nullable();
            $table->timestamps();

            $table->index(['provider', 'public_id'], 'idx_media_provider_public_id');
            $table->index(['scope', 'created_at'], 'idx_media_scope_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_assets');
    }
};
