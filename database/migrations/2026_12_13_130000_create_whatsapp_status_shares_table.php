<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * whatsapp_status_shares tablosu canlıda önceden var olabilir (mevcut kayıtlar korunur).
 * Tablo yoksa oluşturur; varsa SADECE eksik sütunları ekler. Hiçbir sütun/kayıt silinmez veya değiştirilmez.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('whatsapp_status_shares')) {
            Schema::create('whatsapp_status_shares', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('listing_id')->index();
                $table->string('slot', 10)->nullable();
                $table->date('shared_on')->nullable()->index();
                $table->boolean('is_test')->default(false);
                $table->string('status', 20)->default('sending');
                $table->string('provider_id', 200)->nullable();
                $table->string('error_code', 60)->nullable();
                $table->timestamps();
            });

            return;
        }

        $columns = [
            'listing_id' => fn (Blueprint $t) => $t->unsignedBigInteger('listing_id')->nullable()->index(),
            'slot' => fn (Blueprint $t) => $t->string('slot', 10)->nullable(),
            'shared_on' => fn (Blueprint $t) => $t->date('shared_on')->nullable()->index(),
            'is_test' => fn (Blueprint $t) => $t->boolean('is_test')->default(false),
            'status' => fn (Blueprint $t) => $t->string('status', 20)->nullable(),
            'provider_id' => fn (Blueprint $t) => $t->string('provider_id', 200)->nullable(),
            'error_code' => fn (Blueprint $t) => $t->string('error_code', 60)->nullable(),
            'created_at' => fn (Blueprint $t) => $t->timestamp('created_at')->nullable(),
            'updated_at' => fn (Blueprint $t) => $t->timestamp('updated_at')->nullable(),
        ];
        foreach ($columns as $name => $define) {
            if (! Schema::hasColumn('whatsapp_status_shares', $name)) {
                Schema::table('whatsapp_status_shares', fn (Blueprint $table) => $define($table));
            }
        }
    }

    public function down(): void
    {
        // Mevcut tabloyu ve kayıtları korumak için geri alma işlemi bilerek boş bırakıldı.
    }
};
