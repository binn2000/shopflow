<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Support\Authorization\PermissionCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * First-run bootstrap for a real installation (TASK-034): company + first store + Owner account.
 * The password is prompted (or read from SHOPFLOW_OWNER_PASSWORD for automation), never a command argument.
 */
class CreateOwner extends Command
{
    protected $signature = 'shopflow:create-owner
        {--company= : Company name}
        {--store= : First store name}
        {--name= : Owner full name}
        {--email= : Owner email (login)}';

    protected $description = 'Create the company, its first store and the Owner account on a fresh installation';

    public function handle(): int
    {
        if (! Role::query()->where('name', PermissionCatalog::OWNER)->exists()) {
            $this->error('Roles are missing. Run: php artisan db:seed --class=RolesAndPermissionsSeeder --force');

            return self::FAILURE;
        }

        $input = [
            'company' => $this->option('company') ?: $this->ask('Company name'),
            'store' => $this->option('store') ?: $this->ask('First store name', 'Main Store'),
            'name' => $this->option('name') ?: $this->ask('Owner name'),
            'email' => $this->option('email') ?: $this->ask('Owner email'),
            'password' => getenv('SHOPFLOW_OWNER_PASSWORD') ?: $this->secret('Owner password (min 12 characters)'),
        ];
        $validator = Validator::make($input, [
            'company' => ['required', 'string', 'max:255'],
            'store' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:200'],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($input) {
            $company = Company::query()->create(['name' => $input['company']]);
            $store = (new Store(['name' => $input['store']]))->forceFill(['company_id' => $company->id, 'code' => 'MAIN']);
            $store->save();
            $user = new User(['name' => $input['name'], 'email' => mb_strtolower($input['email']), 'password' => $input['password']]);
            $user->company_id = $company->id;
            $user->email_verified_at = now();
            $user->save();
            $user->roles()->sync([Role::query()->where('name', PermissionCatalog::OWNER)->value('id')]);
            $user->stores()->sync([$store->id]);

            return $user;
        });

        $this->info("Owner {$user->email} created. Sign in at /admin or in the app, then add staff and stores.");

        return self::SUCCESS;
    }
}
