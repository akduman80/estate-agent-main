<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_status_shares', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('listing_id')->index();
            $table->string('slot', 10)->nullable();
            $table->date('shared_on')->index();
            $table->boolean('is_test')->default(false);
            $table->string('status', 20)->default('sending');
            $table->string('provider_id', 200)->nullable();
            $table->string('error_code', 60)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_status_shares');
    }
};
