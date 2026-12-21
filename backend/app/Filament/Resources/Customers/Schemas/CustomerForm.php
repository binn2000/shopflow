<?php

namespace App\Filament\Resources\Customers\Schemas;

use App\Models\Customer;
use App\Support\Phone;
use Closure;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

/**
 * Mirrors App\Http\Requests\Customers\CustomerRules. Uniqueness is checked on the normalised phone /
 * lower-cased email, within the tenant, including soft-deleted customers.
 */
class CustomerForm
{
    public static function configure(Schema $schema): Schema
    {
        $uniqueAmongCompany = fn (string $column, Closure $normalize, string $message) => fn (?Customer $record) => function (string $attribute, mixed $value, Closure $fail) use ($column, $normalize, $message, $record) {
            $normalized = $normalize($value);
            if ($normalized === null) {
                return;
            }
            $taken = Customer::withTrashed()
                ->where('company_id', Filament::getTenant()?->getKey())
                ->where($column, $normalized)
                ->when($record, fn ($q) => $q->whereKeyNot($record->id))
                ->exists();
            if ($taken) {
                $fail($message);
            }
        };

        return $schema->columns(2)->components([
            TextInput::make('code')->disabled()->dehydrated(false)->placeholder(__('Assigned automatically'))->visibleOn('edit'),
            TextInput::make('name')->required()->maxLength(120),
            TextInput::make('phone')
                ->tel()
                ->maxLength(30)
                ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) {
                    $n = Phone::normalize(is_string($value) ? $value : null);
                    if ($n !== null && ! Phone::isValid($n)) {
                        $fail(__('The phone number is not valid.'));
                    }
                })
                ->rule($uniqueAmongCompany('phone', fn ($v) => Phone::normalize(is_string($v) ? $v : null), 'A customer with this phone number already exists.')),
            TextInput::make('email')
                ->email()
                ->maxLength(255)
                ->rule($uniqueAmongCompany('email', fn ($v) => is_string($v) && trim($v) !== '' ? mb_strtolower(trim($v)) : null, 'A customer with this email already exists.')),
            TextInput::make('address')->maxLength(255)->columnSpanFull(),
            Textarea::make('note')->maxLength(500)->columnSpanFull(),
            Toggle::make('is_active')->default(true),
        ]);
    }
}
