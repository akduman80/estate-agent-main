<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tek danışman yapısı: admin işareti, işletme talepleri, işlem kayıtları ve site içi bildirimler.
 * Yalnız yeni tablo ve varsayılanı false olan bir alan ekler. Mevcut danışman bağlantıları,
 * ilanlar, roller ve EİDS alanları değişmez; hiçbir tablo silinmez.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'is_admin')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->boolean('is_admin')->default(false)->after('role');
            });
        }

        // Admin: yalnız rolü zaten supervisor olan hesap işaretlenir; rolü ve yetkileri değişmez.
        $emails = array_filter(array_map(fn ($e) => mb_strtolower(trim($e)), explode(',', (string) config('consultants.admin_emails'))));
        $query = DB::table('users')->where('role', 'supervisor');
        $adminIds = $emails
            ? (clone $query)->whereIn(DB::raw('LOWER(email)'), $emails)->pluck('id')->all()
            : (clone $query)->whereIn('id', config('listings.exempt_owner_ids', []))->pluck('id')->all();
        if ($adminIds === []) {
            $adminIds = array_filter([(clone $query)->orderBy('id')->value('id')]);
        }
        if ($adminIds !== []) {
            DB::table('users')->whereIn('id', $adminIds)->update(['is_admin' => true]);
        }

        Schema::create('consultant_requests', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('business_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('requested_by_id')->nullable()->constrained('users')->nullOnDelete();
            // Eşleşen üye yalnız sunucuda tutulur; işletmeye hiçbir zaman gösterilmez.
            $table->foreignId('target_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('phone', 32);
            $table->string('phone_normalized', 16);
            $table->string('status', 20)->default('pending');
            $table->timestamp('expires_at');
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'status']);
            $table->index(['business_id', 'phone_normalized', 'status']);
            $table->index(['target_user_id', 'status']);
        });

        Schema::create('consultant_membership_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('consultant_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('business_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('previous_business_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('consultant_request_id')->nullable()->constrained('consultant_requests')->nullOnDelete();
            $table->string('action', 30);
            // Hesap silinse de kim/kimi bilgisi okunabilsin diye adlar ayrıca saklanır.
            $table->string('consultant_name')->nullable();
            $table->string('business_name')->nullable();
            $table->string('actor_name')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['consultant_id', 'created_at']);
        });

        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->morphs('notifiable');
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('consultant_membership_logs');
        Schema::dropIfExists('consultant_requests');
        // notifications ve users.is_admin geri alınırken bilinçli olarak bırakılır (veri kaybı olmasın).
    }
};
