<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Support\UserAccess;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    /** @var array{roles: list<string>, stores: list<string>} */
    private array $accessBefore = ['roles' => [], 'stores' => []];

    protected function beforeSave(): void
    {
        /** @var User $user */
        $user = $this->getRecord();
        $this->accessBefore = UserAccess::snapshot($user);
    }

    protected function afterSave(): void
    {
        /** @var User $user */
        $user = $this->getRecord();
        UserAccess::auditChange($user, $this->accessBefore);
        if (! $user->is_active) {
            $user->tokens()->delete(); // a deactivated user is signed out everywhere (ADR-030)
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
