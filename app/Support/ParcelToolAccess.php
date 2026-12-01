<?php
namespace App\Support;

class ParcelToolAccess
{
    public static function admin(): bool
    {
        $user=auth()->user();
        return $user && $user->isActive() && $user->email_verified_at && $user->role===\App\Enums\UserRole::SUPERVISOR;
    }
    public static function authorize(): void { abort_unless(self::admin(),403); }
}
