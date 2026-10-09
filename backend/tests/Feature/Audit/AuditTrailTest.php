<?php

namespace Tests\Feature\Audit;

use App\Actions\Orders\CancelOrder;
use App\Actions\Orders\Checkout;
use App\Actions\Purchasing\ChangePurchaseOrderStatus;
use App\Actions\Purchasing\CreatePurchaseOrder;
use App\Actions\Purchasing\ReceivePurchaseOrder;
use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Enums\InventoryTransactionType as T;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog as P;
use App\Support\DiscountApproval;
use App\Support\SaleFingerprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use LogicException;
use RuntimeException;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class AuditTrailTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    private Store $main;

    private Store $branch;

    private ProductVariant $coke;

    private User $cashier;

    private User $manager;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
        $this->main = Store::factory()->for($this->company)->create(['name' => 'Main']);
        $this->branch = Store::factory()->for($this->company)->create(['name' => 'Branch']);
        $this->coke = Product::factory()->for($this->company)->create(['name' => 'Coke', 'sku' => 'COKE', 'price' => 12000, 'cost_price' => 7000, 'vat_rate' => 10])->defaultVariant;
        app(InventoryService::class)->move($this->main, T::Purchase, [new StockLine($this->coke->id, 100)]);
        $this->cashier = $this->userWithRole(P::CASHIER, $this->company, [$this->main]);
        $this->manager = $this->userWithRole(P::MANAGER, $this->company, [$this->main]);
        $this->owner = $this->userWithRole(P::OWNER, $this->company);
    }

    /** @return list<string> */
    private function events(): array
    {
        return AuditLog::query()->orderBy('id')->pluck('event')->all();
    }

    private function last(string $event): AuditLog
    {
        return AuditLog::query()->where('event', $event)->orderByDesc('id')->firstOrFail();
    }

    private function sell(int $qty = 1, array $extra = [], ?User $as = null, ?string $key = null): Order
    {
        return app(Checkout::class)->execute($this->main, $as ?? $this->cashier, $key ?? (string) Str::uuid(), $extra + [
            'lines' => [['product_variant_id' => $this->coke->id, 'quantity' => $qty]],
            'expected_total' => 12000 * $qty,
            'payments' => [['method' => 'cash', 'amount' => 12000 * $qty]],
        ])->order;
    }

    public function test_an_entry_records_who_where_what_and_from_where(): void
    {
        $log = Audit::record(AuditEvent::OrderCancelled, 'Cancelled order X', null, $this->manager, $this->main->id, old: ['status' => 'completed'], new: ['status' => 'cancelled'], context: ['reason' => 'x']);

        $this->assertSame($this->company->id, $log->company_id); // derived from the actor
        $this->assertSame($this->main->id, $log->store_id);
        $this->assertSame($this->manager->id, $log->user_id);
        $this->assertSame("{$this->manager->name} <{$this->manager->email}>", $log->actor_label);
        $this->assertSame('order.cancelled', $log->event);
        $this->assertSame(['status' => 'completed'], $log->old_values);
        $this->assertNotNull($log->created_at);
    }

    public function test_secrets_are_redacted_and_long_text_is_cut(): void
    {
        $log = Audit::record('test.event', 'x', null, $this->manager, new: [
            'password' => 'hunter2', 'api_token' => 'abc', 'nested' => ['client_secret' => 's3cr3t', 'ok' => 1], 'note' => str_repeat('a', 900),
        ], context: ['Authorization' => 'Bearer zzz']);

        $this->assertSame('[redacted]', $log->new_values['password']);
        $this->assertSame('[redacted]', $log->new_values['api_token']);
        $this->assertSame('[redacted]', $log->new_values['nested']['client_secret']);
        $this->assertSame(1, $log->new_values['nested']['ok']);
        $this->assertSame(501, mb_strlen($log->new_values['note']));
        $this->assertSame('[redacted]', $log->context['Authorization']);
        $this->assertStringNotContainsString('hunter2', (string) json_encode(DB::table('audit_logs')->get()));
    }

    public function test_entries_cannot_be_changed_or_deleted(): void
    {
        $log = Audit::record('test.event', 'x', null, $this->manager);

        $edit = function () use ($log) {
            $log->summary = 'edited';
            $log->save();
        };
        foreach ([$edit, fn () => $log->delete()] as $attempt) {
            try {
                $attempt();
                $this->fail('An audit entry was modified.');
            } catch (LogicException $e) {
                $this->assertMatchesRegularExpression('/immutable|cannot be deleted/', $e->getMessage());
            }
        }
        $this->assertSame('x', $log->fresh()->summary);
    }

    public function test_changes_to_sensitive_models_are_recorded_for_signed_in_users_only(): void
    {
        // Seeders / factories / jobs: nobody is signed in, so no entries (setUp created a lot of rows).
        $this->assertSame(0, AuditLog::where('event', 'like', '%.created')->count());

        Sanctum::actingAs($this->manager);
        $this->patchJson("/api/v1/products/{$this->coke->product_id}/variants/{$this->coke->id}", ['price' => 13500, 'cost_price' => 7200])->assertOk();

        $log = $this->last('product_variant.updated');
        $this->assertSame($this->manager->id, $log->user_id);
        $this->assertSame($this->company->id, $log->company_id);
        $this->assertSame('product_variant', $log->subject_type);
        $this->assertSame($this->coke->id, $log->subject_id);
        $this->assertSame(['price' => 12000, 'cost_price' => 7000], $log->old_values);
        $this->assertSame(['price' => 13500, 'cost_price' => 7200], $log->new_values);
        $this->assertSame('Updated Variant “COKE” (price, cost_price)', $log->summary);
        $this->assertSame('127.0.0.1', $log->ip_address);
    }

    public function test_create_delete_and_restore_are_recorded_and_a_no_op_update_is_not(): void
    {
        Sanctum::actingAs($this->manager);

        $id = $this->postJson('/api/v1/customers', ['name' => 'An', 'phone' => '0912345678'])->assertCreated()->json('data.id');
        $created = $this->last('customer.created');
        $this->assertSame($id, $created->subject_id);
        $this->assertSame('An', $created->new_values['name']);

        $before = AuditLog::count();
        $this->patchJson("/api/v1/customers/{$id}", ['name' => 'An'])->assertOk(); // nothing changed
        $this->assertSame($before, AuditLog::count());

        $this->deleteJson("/api/v1/customers/{$id}")->assertOk();
        $this->assertSame('An', $this->last('customer.deleted')->old_values['name']);

        Customer::withTrashed()->findOrFail($id)->restore();
        $this->assertSame($id, $this->last('customer.restored')->subject_id);
    }

    public function test_a_users_password_is_never_stored(): void
    {
        Sanctum::actingAs($this->owner);
        $target = $this->userWithRole(P::CASHIER, $this->company, [$this->main]);
        $secret = 'Brand-New-Passw0rd!';

        $target->forceFill(['password' => $secret, 'name' => 'Renamed'])->save();

        $log = $this->last('user.updated');
        $this->assertSame('[redacted]', $log->new_values['password']); // the change is visible, the value is not
        $this->assertSame('Renamed', $log->new_values['name']);
        $this->assertStringNotContainsString($secret, (string) json_encode(DB::table('audit_logs')->get()));
        $this->assertStringNotContainsString($target->fresh()->password, (string) json_encode(DB::table('audit_logs')->get()));
    }

    public function test_sign_in_failed_sign_in_and_sign_out(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => $this->manager->email, 'password' => 'wrong-password'])->assertUnauthorized();
        $failedKnown = $this->last('auth.login_failed');
        $this->assertSame($this->company->id, $failedKnown->company_id);
        $this->assertNull($failedKnown->user_id);
        $this->assertSame($this->manager->email, $failedKnown->context['email']);
        $this->assertSame($this->manager->id, $failedKnown->subject_id);

        $this->postJson('/api/v1/auth/login', ['email' => 'Nobody@Example.com', 'password' => 'wrong-password'])->assertUnauthorized();
        $failedUnknown = $this->last('auth.login_failed');
        $this->assertNull($failedUnknown->company_id); // only a Super Admin can ever see it
        $this->assertSame('nobody@example.com', $failedUnknown->context['email']);
        $this->assertSame($failedKnown->summary, $failedUnknown->summary); // the entry itself does not tell them apart
        $this->assertStringNotContainsString('wrong-password', (string) json_encode(DB::table('audit_logs')->get()));

        $token = $this->postJson('/api/v1/auth/login', ['email' => $this->manager->email, 'password' => 'password'])->assertOk()->json('data.token');
        $login = $this->last('auth.login');
        $this->assertSame($this->manager->id, $login->user_id);
        $this->assertStringNotContainsString($token, (string) json_encode(DB::table('audit_logs')->get()));

        $this->withHeader('Authorization', "Bearer {$token}")->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertSame($this->manager->id, $this->last('auth.logout')->user_id);
    }

    public function test_cancelling_an_order_is_recorded_with_the_reason(): void
    {
        $order = $this->sell(2);

        app(CancelOrder::class)->execute($order, $this->manager, 'Customer left');

        $log = $this->last('order.cancelled');
        $this->assertSame($this->manager->id, $log->user_id);
        $this->assertSame($this->main->id, $log->store_id);
        $this->assertSame($order->id, $log->subject_id);
        $this->assertSame(['status' => 'completed'], $log->old_values);
        $this->assertSame(['status' => 'cancelled'], $log->new_values);
        $this->assertSame('Customer left', $log->context['reason']);
    }

    public function test_discounts_above_the_limit_are_recorded_either_way(): void
    {
        // A manager may exceed the cashier limit on their own authority…
        $override = $this->sell(1, ['order_discount' => ['type' => 'percent', 'value' => 50], 'expected_total' => 6000, 'payments' => [['method' => 'cash', 'amount' => 6000]]], $this->manager);
        $log = $this->last('discount.override');
        $this->assertSame($this->manager->id, $log->user_id);
        $this->assertSame($override->id, $log->subject_id);
        $this->assertSame(6000, $log->context['order_discount']);

        // …a cashier needs an approval for exactly this sale.
        $key = (string) Str::uuid();
        $body = ['lines' => [['product_variant_id' => $this->coke->id, 'quantity' => 1]], 'order_discount' => ['type' => 'percent', 'value' => 20], 'expected_total' => 9600, 'payments' => [['method' => 'cash', 'amount' => 9600]]];
        $token = DiscountApproval::issue($this->manager, $this->company->id, $this->cashier->id, $this->main->id, $key, SaleFingerprint::cart($body['lines'], $body['order_discount']))['token'];
        $order = $this->sell(1, $body + ['discount_approval_token' => $token], $this->cashier, $key);

        $approved = $this->last('discount.approved');
        $this->assertSame($this->cashier->id, $approved->user_id);
        $this->assertSame($this->manager->id, $approved->context['approver_id']);
        $this->assertSame($order->id, $approved->subject_id);
        $this->assertStringNotContainsString($token, (string) json_encode(DB::table('audit_logs')->get()));
    }

    public function test_discount_approvals_issued_and_refused_are_recorded(): void
    {
        $this->manager->forceFill(['email' => 'boss@shopflow.test', 'password' => 'secret-pass'])->save();
        Sanctum::actingAs($this->cashier);
        $sale = ['store_id' => $this->main->id, 'sale_key' => (string) Str::uuid(), 'lines' => [['product_variant_id' => $this->coke->id, 'quantity' => 1]], 'order_discount' => null];

        $this->postJson('/api/v1/pos/discount-approvals', $sale + ['email' => 'boss@shopflow.test', 'password' => 'not-it'])->assertUnprocessable();
        $refused = $this->last('discount.approval_failed');
        $this->assertSame($this->cashier->id, $refused->user_id);
        $this->assertSame('boss@shopflow.test', $refused->context['attempted_email']);
        $this->assertStringNotContainsString('not-it', (string) json_encode(DB::table('audit_logs')->get()));

        $this->postJson('/api/v1/pos/discount-approvals', $sale + ['email' => 'boss@shopflow.test', 'password' => 'secret-pass'])->assertOk();
        $issued = $this->last('discount.approval_issued');
        $this->assertSame($this->manager->id, $issued->context['approver_id']);
        $this->assertStringNotContainsString('secret-pass', (string) json_encode(DB::table('audit_logs')->get()));
    }

    public function test_stock_adjustments_and_transfers_are_recorded(): void
    {
        Sanctum::actingAs($this->manager);
        $this->postJson("/api/v1/stores/{$this->main->id}/stock-adjustments", [
            'reason' => 'damage', 'note' => 'dropped', 'items' => [['product_variant_id' => $this->coke->id, 'quantity_change' => -3]],
        ])->assertCreated();
        $adj = $this->last('stock_adjustment.created');
        $this->assertSame($this->main->id, $adj->store_id);
        $this->assertSame(-3, $adj->context['quantity_change']);
        $this->assertSame('damage', $adj->context['reason']);

        $id = $this->postJson("/api/v1/stores/{$this->main->id}/stock-transfers", ['to_store_id' => $this->branch->id, 'items' => [['product_variant_id' => $this->coke->id, 'quantity' => 5]]])->assertCreated()->json('data.id');
        $this->assertSame($this->branch->id, $this->last('stock_transfer.sent')->context['to_store_id']);
        $this->assertSame(5, $this->last('stock_transfer.sent')->context['units']);

        $branchManager = $this->userWithRole(P::MANAGER, $this->company, [$this->branch]);
        Sanctum::actingAs($branchManager);
        $this->postJson("/api/v1/stores/{$this->branch->id}/stock-transfers/{$id}/receive", ['items' => [['product_variant_id' => $this->coke->id, 'quantity_received' => 4]]])->assertOk();
        $received = $this->last('stock_transfer.received');
        $this->assertSame($branchManager->id, $received->user_id);
        $this->assertSame(1, $received->context['shortage_units']);

        Sanctum::actingAs($this->manager);
        $second = $this->postJson("/api/v1/stores/{$this->main->id}/stock-transfers", ['to_store_id' => $this->branch->id, 'items' => [['product_variant_id' => $this->coke->id, 'quantity' => 2]]])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/stores/{$this->main->id}/stock-transfers/{$second}/cancel", ['note' => 'mistake'])->assertOk();
        $this->assertSame('mistake', $this->last('stock_transfer.cancelled')->context['note']);
    }

    public function test_purchase_order_steps_are_recorded(): void
    {
        $supplier = Supplier::factory()->for($this->company)->create();
        $po = app(CreatePurchaseOrder::class)->execute($this->main, $supplier, $this->manager, ['items' => [['product_variant_id' => $this->coke->id, 'quantity' => 10, 'unit_cost' => 7000]]]);

        app(ChangePurchaseOrderStatus::class)->place($po, $this->manager);
        $placed = $this->last('purchase_order.placed');
        $this->assertSame(['status' => 'draft'], $placed->old_values);
        $this->assertSame(['status' => 'ordered'], $placed->new_values);

        app(ReceivePurchaseOrder::class)->execute($po, $this->owner, [['product_variant_id' => $this->coke->id, 'quantity' => 4, 'unit_cost' => 7300]]);
        $received = $this->last('purchase_order.received');
        $this->assertSame($this->owner->id, $received->user_id);
        $this->assertSame(29200, $received->context['total']);
        $this->assertSame([$this->coke->id], $received->context['cost_prices_updated']);

        app(ChangePurchaseOrderStatus::class)->close($po, $this->manager, 'Supplier short');
        $this->assertSame('Supplier short', $this->last('purchase_order.closed')->context['reason']);

        $other = app(CreatePurchaseOrder::class)->execute($this->main, $supplier, $this->manager, ['items' => [['product_variant_id' => $this->coke->id, 'quantity' => 1, 'unit_cost' => 1]]]);
        app(ChangePurchaseOrderStatus::class)->cancel($other, $this->manager, 'Duplicate');
        $this->assertSame('Duplicate', $this->last('purchase_order.cancelled')->context['reason']);
    }

    public function test_exports_requests_and_downloads_are_recorded(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->manager);

        $id = $this->postJson("/api/v1/stores/{$this->main->id}/exports", ['type' => 'stock'])->assertStatus(202)->json('data.id');
        $requested = $this->last('export.requested');
        $this->assertSame($this->manager->id, $requested->user_id);
        $this->assertSame('stock', $requested->context['type']);
        $this->assertSame($id, $requested->subject_id);

        $link = $this->getJson("/api/v1/exports/{$id}/link")->assertOk()->json('data.url');
        $this->assertSame($id, $this->last('export.link_issued')->subject_id);
        $this->assertStringNotContainsString($link, (string) json_encode(DB::table('audit_logs')->get())); // never the signed URL
    }

    public function test_an_action_and_its_entry_succeed_or_fail_together(): void
    {
        $order = $this->sell(2);
        AuditLog::creating(fn () => throw new RuntimeException('audit store down'));

        try {
            app(CancelOrder::class)->execute($order, $this->manager, 'x');
            $this->fail('The cancellation should have failed with its audit entry.');
        } catch (RuntimeException $e) {
            $this->assertSame('audit store down', $e->getMessage());
        }

        $this->assertSame('completed', $order->fresh()->status->value);
        $this->assertSame(98, app(InventoryService::class)->quantity($this->main, $this->coke)); // stock was not returned
    }
}
