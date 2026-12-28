<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bitiş tarihi listing_eids_verifications.expires_at alanındadır; burada son kontrol ve uyarı kaydı eklenir. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_eids_verifications', function (Blueprint $table): void {
            $table->timestamp('expiry_checked_at')->nullable();
            $table->string('expiry_check_result', 20)->nullable();
            $table->index('expires_at', 'listing_eids_expires_at_index');
        });
        Schema::create('eids_expiry_notices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->dateTime('ends_at');
            $table->string('kind', 20);
            $table->string('channel', 10);
            $table->string('recipient', 40);
            $table->timestamp('sent_at');
            $table->unique(['listing_id', 'ends_at', 'kind', 'channel', 'recipient'], 'eids_expiry_notice_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eids_expiry_notices');
        Schema::table('listing_eids_verifications', function (Blueprint $table): void {
            $table->dropIndex('listing_eids_expires_at_index');
            $table->dropColumn(['expiry_checked_at', 'expiry_check_result']);
        });
    }
};
