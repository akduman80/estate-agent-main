<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->timestamp('renewed_at')->nullable();
            $table->unsignedInteger('renew_count')->default(0);
            $table->index(['publication_status', 'expires_at'], 'listings_status_expiry_index');
            $table->index(['publication_status', 'expired_at'], 'listings_status_expired_index');
        });
        Schema::create('listing_lifecycle_state', function (Blueprint $table): void {
            $table->unsignedInteger('id')->primary();
            $table->timestamp('activated_at')->nullable();
        });
        DB::table('listing_lifecycle_state')->insert(['id' => 1]);
        Schema::create('listing_lifecycle_notices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('cycle');
            $table->string('kind', 32);
            $table->timestamp('sent_at');
            $table->unique(['listing_id', 'cycle', 'kind'], 'listing_lifecycle_notice_unique');
        });
        // Independent audit/outbox survives deletion of the listing and its owner.
        Schema::create('listing_lifecycle_deletions', function (Blueprint $table): void {
            $table->unsignedBigInteger('listing_id')->primary();
            $table->unsignedBigInteger('owner_id');
            $table->string('title');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('expired_at');
            $table->timestamp('deleted_at');
            $table->json('pending_files');
            $table->timestamp('files_cleaned_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_lifecycle_notices');
        Schema::dropIfExists('listing_lifecycle_deletions');
        Schema::dropIfExists('listing_lifecycle_state');
        Schema::table('listings', function (Blueprint $table): void {
            $table->dropIndex('listings_status_expiry_index');
            $table->dropIndex('listings_status_expired_index');
            $table->dropColumn(['expires_at', 'expired_at', 'renewed_at', 'renew_count']);
        });
    }
};
