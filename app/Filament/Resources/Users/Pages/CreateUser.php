<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;
use Spatie\Permission\Models\Role;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['email_verified_at'] = $data['email_verified_at'] ?? now();
        return $data;
    }

    protected function afterCreate(): void
    {
        $user = $this->record;
        if ($user->roles()->count() === 0) {
            self::syncDefaultSpatieRoles($user);
        }
    }

    public static function syncDefaultSpatieRoles(\App\Models\User $user): void
    {
        $panelUser = Role::firstOrCreate(['name' => 'panel_user', 'guard_name' => 'web']);
        $rolesToAssign = [$panelUser];

        switch ($user->role) {
            case 'admin':
            case 'super_admin':
                $rolesToAssign[] = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
                break;
            case 'owner':
                $rolesToAssign[] = Role::firstOrCreate(['name' => 'owner', 'guard_name' => 'web']);
                $rolesToAssign[] = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
                break;
            case 'kasir':
                $rolesToAssign[] = Role::firstOrCreate(['name' => 'kasir', 'guard_name' => 'web']);
                break;
            case 'kurir':
                $rolesToAssign[] = Role::firstOrCreate(['name' => 'kurir', 'guard_name' => 'web']);
                break;
        }

        $user->syncRoles($rolesToAssign);
    }
}
