<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ziyade Emlak danışman ataması: ilana atanmış danışman ve danışman unvan/fotoğrafı.
 * Yalnızca boş (nullable) alan ekler; mevcut veriyi değiştirmez. EİDS tabloları değişmez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->foreignId('assigned_consultant_id')->nullable()->after('created_by_id')->constrained('users')->nullOnDelete();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('title', 120)->nullable()->after('last_name');
            $table->string('photo_path')->nullable()->after('title');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['title', 'photo_path']);
        });

        Schema::table('listings', function (Blueprint $table): void {
            $table->dropForeign(['assigned_consultant_id']);
            $table->dropColumn('assigned_consultant_id');
        });
    }
};
