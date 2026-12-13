<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_status_shares', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('listing_id')->unique();
            $table->timestamp('scheduled_at')->nullable();
            $table->unsignedTinyInteger('position')->nullable();
            $table->timestamp('shared_at')->nullable()->index();
            $table->unique(['scheduled_at', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_status_shares');
    }
};
