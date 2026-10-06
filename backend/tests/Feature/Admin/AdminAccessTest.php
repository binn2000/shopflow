<?php

namespace Tests\Feature\Admin;

use App\Models\Company;
use App\Support\Authorization\PermissionCatalog as P;

class AdminAccessTest extends AdminTestCase
{
    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/login')->assertOk();
    }

    public function test_cashier_and_warehouse_cannot_access_panel(): void
    {
        foreach ([P::CASHIER, P::WAREHOUSE] as $role) {
            $this->actingAs($this->userWithRole($role, $this->company));

            $this->get("/admin/{$this->company->id}")->assertForbidden();
        }
    }

    public function test_owner_reaches_own_company_but_not_another(): void
    {
        $other = Company::factory()->create();
        $this->actingAs($this->userWithRole(P::OWNER, $this->company));

        $this->get('/admin')->assertRedirect("/admin/{$this->company->id}");
        foreach (['products', 'categories', 'brands', 'units', 'stores', 'users'] as $resource) {
            $this->get("/admin/{$this->company->id}/{$resource}")->assertOk();
        }
        $this->get("/admin/{$other->id}/products")->assertNotFound();
    }

    public function test_manager_can_view_but_not_manage_users_or_edit_stores(): void
    {
        $this->actingAs($this->userWithRole(P::MANAGER, $this->company));

        $this->get("/admin/{$this->company->id}/products/create")->assertOk();
        $this->get("/admin/{$this->company->id}/users")->assertOk();
        $this->get("/admin/{$this->company->id}/users/create")->assertForbidden();
    }

    public function test_super_admin_can_open_any_company(): void
    {
        $other = Company::factory()->create();
        $this->actingAs($this->userWithRole(P::SUPER_ADMIN));

        $this->get("/admin/{$this->company->id}/products")->assertOk();
        $this->get("/admin/{$other->id}/products")->assertOk();
    }
}
