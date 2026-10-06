<?php

namespace Tests\Feature\Admin;

use App\Models\Company;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

abstract class AdminTestCase extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    protected Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create(['name' => 'Acme']);
        Filament::setCurrentPanel('admin');
    }

    /** Log in to the panel as $user inside $tenant (defaults to the user's company). */
    protected function loginToPanel(User $user, ?Company $tenant = null): void
    {
        $this->actingAs($user);
        Filament::setTenant($tenant ?? $this->company);
        Filament::bootCurrentPanel();
    }
}
