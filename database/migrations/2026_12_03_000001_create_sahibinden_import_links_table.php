<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sahibinden_import_links', function (Blueprint $table) {
            $table->id();
            $table->string('external_id', 64)->unique();
            $table->foreignId('listing_id')->nullable()->unique()->constrained('listings')->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('advisor');
            $table->longText('source_payload');
            $table->string('audit_path');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sahibinden_import_links');
    }
};
