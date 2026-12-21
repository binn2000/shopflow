<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\Role;
use App\Models\Store;
use App\Support\Authorization\PermissionCatalog;
use Closure;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Password;

/**
 * Company staff. Super Admin role can never be granted from here (privilege escalation guard).
 * Store options are tenant-scoped, so only the current company's stores can be assigned.
 */
class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        $notSuperAdmin = fn (Builder $query) => $query->where('name', '!=', PermissionCatalog::SUPER_ADMIN)->orderBy('id');

        return $schema->components([
            Section::make(__('Account'))->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(255),
                TextInput::make('email')->email()->required()->maxLength(255)
                    ->unique(ignoreRecord: true), // emails are global (login), not per company
                TextInput::make('password')
                    ->password()
                    ->revealable()
                    ->rule(Password::min(8))
                    ->required(fn (string $operation) => $operation === 'create')
                    ->dehydrated(fn (?string $state) => filled($state)) // blank on edit = keep
                    ->helperText(fn (string $operation) => $operation === 'edit' ? 'Leave blank to keep the current password.' : null),
                Select::make('locale')->label('Language')
                    ->options(['en' => __('English'), 'vi' => __('Tiếng Việt')])
                    ->placeholder(__('Default'))
                    ->helperText(__('Used for this user\'s admin panel, notifications and emails.')),
                Toggle::make('is_active')->label('Active')->default(true)
                    ->helperText(__('Inactive users cannot sign in and are signed out everywhere.')),
            ]),
            Section::make(__('Access'))->schema([
                Select::make('roles')
                    ->relationship('roles', 'label', modifyQueryUsing: $notSuperAdmin)
                    ->multiple()
                    ->preload()
                    ->required()
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail) {
                        $ids = array_map('intval', (array) $value);
                        if (Role::whereIn('id', $ids)->where('name', PermissionCatalog::SUPER_ADMIN)->exists()) {
                            $fail(__('The Super Admin role cannot be assigned here.'));
                        }
                    }),
                CheckboxList::make('stores')
                    ->relationship('stores', 'name')
                    // Options are tenant-scoped, but a crafted request could still post foreign ids.
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail) {
                        $ids = array_values(array_unique(array_map('intval', (array) $value)));
                        $tenantId = Filament::getTenant()?->getKey();
                        $valid = Store::query()->whereIn('id', $ids)->where('company_id', $tenantId)->count();
                        if ($valid !== count($ids)) {
                            $fail(__('Only stores of this company can be assigned.'));
                        }
                    })
                    ->columns(2)
                    ->helperText(__('Owners automatically have access to every store of the company.')),
            ]),
        ]);
    }
}
