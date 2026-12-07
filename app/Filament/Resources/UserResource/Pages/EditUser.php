<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Enums\UserRole;
use App\Filament\Resources\UserResource;
use App\Models\User;
use App\Services\ConsultantMembershipService;
use App\Services\SupervisorUserService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var User $user */
        $user = $this->record->loadMissing('businessProfile');
        $profile = $user->businessProfile;

        return array_merge($data, [
            'password' => null,
            'identity_number' => null,
            'email_verified' => filled($user->email_verified_at),
            'phone_verified' => filled($user->phone_verified_at),
            'consultant_business_id' => $user->role === UserRole::CONSULTANT ? $user->activeBusiness()?->id : null,
            'business_office_name' => $profile?->office_name,
            'business_license_number' => $profile?->license_number,
            'business_tax_office' => $profile?->tax_office,
            'business_tax_office_city_code' => $profile?->tax_office_city_code,
            'business_tax_office_code' => $profile?->tax_office_code,
            'business_tax_number' => null,
            'business_phone' => $profile?->business_phone,
            'business_address' => $profile?->address,
            'business_approval_status' => $profile?->approval_status?->value,
            'business_review_note' => $profile?->review_note,
        ]);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $record */
        try {
            return $this->updateWithConsultantRules($record, $data);
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();

            throw ValidationException::withMessages(collect($exception->errors())
                ->mapWithKeys(fn ($messages, $key) => ['data.'.$key => $messages])->all());
        }
    }

    /**
     * Danışman ataması: yalnız Bireysel üye (veya başka işletmeye geçen danışman) Danışman yapılabilir.
     * Atama üyenin onayını beklemeden geçerlidir. Danışman → Bireysel, işletmeden çıkarmadır.
     */
    private function updateWithConsultantRules(User $record, array $data): User
    {
        $users = app(SupervisorUserService::class);
        $membership = app(ConsultantMembershipService::class);
        $actor = auth()->user();
        $newRole = UserResource::roleValue($data['role'] ?? null);
        $oldRole = $record->role;

        if ($newRole !== UserRole::CONSULTANT->value && $oldRole !== UserRole::CONSULTANT) {
            return $users->update($record, $data);
        }

        abort_unless(UserResource::canAssignConsultants() && $actor?->isActive(), 403);

        return DB::transaction(function () use ($record, $data, $users, $membership, $actor, $newRole, $oldRole): User {
            if ($newRole === UserRole::CONSULTANT->value) {
                if (! in_array($oldRole, [UserRole::INDIVIDUAL, UserRole::CONSULTANT], true)) {
                    throw ValidationException::withMessages(['role' => 'Admin, supervisor, editör ve emlak işletmesi hesapları danışmana çevrilemez. Yalnız Bireysel üyeler danışman yapılabilir.']);
                }

                $business = User::query()->find($data['consultant_business_id'] ?? null);
                if (! $business || ! array_key_exists($business->id, ConsultantMembershipService::businessOptions())) {
                    throw ValidationException::withMessages(['consultant_business_id' => 'Bağlı olduğu emlak işletmesini seçin.']);
                }

                // Önce diğer alanlar mevcut rolüyle kaydedilir, ardından atama yapılır.
                $users->update($record, ['role' => $oldRole->value] + $data);

                return $membership->directAssign($actor, $record->refresh(), $business);
            }

            if ($newRole !== UserRole::INDIVIDUAL->value) {
                throw ValidationException::withMessages(['role' => 'Danışman hesabı yalnız Bireysel üyeliğe döndürülebilir. Önce işletmeden çıkarın.']);
            }

            $users->update($record, ['role' => UserRole::CONSULTANT->value] + $data);
            $record->refresh();
            if ($record->activeBusiness()) {
                $membership->remove($actor, $record);
            } else {
                $record->forceFill(['role' => UserRole::INDIVIDUAL])->save();
            }

            return $record->refresh();
        });
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Kullanıcı güncellendi';
    }
}
