<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Inventories\Pages\ListInventories;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Models\Store;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Broadcasting\BroadcastManager;
use Livewire\Livewire;

class LiveUpdatesTest extends AdminTestCase
{
    private const KEY = 'test-app-key';

    private const SECRET = 'test-app-secret';

    /** Channel signing needs a real broadcaster; phpunit.xml runs with the `null` one. */
    private function useReverb(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => self::KEY,
            'broadcasting.connections.reverb.secret' => self::SECRET,
            'broadcasting.connections.reverb.app_id' => '1',
            'broadcasting.connections.reverb.options' => ['host' => 'localhost', 'port' => 8080, 'scheme' => 'http', 'useTLS' => false],
        ]);
        app(BroadcastManager::class)->forgetDrivers();
        require base_path('routes/channels.php');
    }

    private function echoOn(): void
    {
        config(['filament.broadcasting.echo' => [
            'broadcaster' => 'reverb', 'key' => self::KEY, 'wsHost' => 'localhost', 'wsPort' => 8080,
            'wssPort' => 8080, 'forceTLS' => false, 'enabledTransports' => ['ws', 'wss'], 'authEndpoint' => '/broadcasting/auth',
        ]]);
    }

    public function test_the_admin_authorises_its_channels_with_the_web_session(): void
    {
        $this->useReverb();
        $main = Store::factory()->for($this->company)->create();
        $branch = Store::factory()->for($this->company)->create();
        $manager = $this->userWithRole(P::MANAGER, $this->company, [$main]);
        $payload = fn (string $channel) => ['socket_id' => '1234.5678', 'channel_name' => $channel];

        $this->post('/broadcasting/auth', $payload("private-stock.{$main->id}"))->assertRedirect('/admin/login'); // no session

        $res = $this->actingAs($manager)->post('/broadcasting/auth', $payload("private-stock.{$main->id}"))->assertOk();
        $this->assertSame(self::KEY.':'.hash_hmac('sha256', "1234.5678:private-stock.{$main->id}", self::SECRET), $res->json('auth'));
        $this->actingAs($manager)->post('/broadcasting/auth', $payload("private-store.{$main->id}"))->assertOk(); // reports.view
        $this->actingAs($manager)->post('/broadcasting/auth', $payload("private-stock.{$branch->id}"))->assertForbidden(); // not his store
        $this->actingAs($manager)->post('/broadcasting/auth', $payload("private-user.{$this->userWithRole(P::OWNER, $this->company)->id}"))->assertForbidden();
    }

    public function test_pages_listen_to_the_channels_of_the_users_stores_only(): void
    {
        $this->echoOn();
        $main = Store::factory()->for($this->company)->create();
        $branch = Store::factory()->for($this->company)->create();
        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company, [$main]));

        $stock = Livewire::test(ListInventories::class)->instance()->getListeners();
        $this->assertSame('$refresh', $stock["echo-private:stock.{$main->id},.stock.changed"]);
        $this->assertArrayNotHasKey("echo-private:stock.{$branch->id},.stock.changed", $stock);
        $this->assertArrayNotHasKey("echo-private:store.{$main->id},.order.completed", $stock); // a stock page needs no sales events

        $sales = Livewire::test(ListOrders::class)->instance()->getListeners();
        foreach (['order.completed', 'order.cancelled', 'order.returned'] as $event) {
            $this->assertSame('$refresh', $sales["echo-private:store.{$main->id},.{$event}"]);
        }
        $this->assertArrayNotHasKey("echo-private:store.{$branch->id},.order.completed", $sales);
    }

    public function test_an_owner_listens_to_every_store(): void
    {
        $this->echoOn();
        $a = Store::factory()->for($this->company)->create();
        $b = Store::factory()->for($this->company)->create();
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company)); // access_all

        $stock = Livewire::test(ListInventories::class)->instance()->getListeners();
        $this->assertArrayHasKey("echo-private:stock.{$a->id},.stock.changed", $stock);
        $this->assertArrayHasKey("echo-private:stock.{$b->id},.stock.changed", $stock);
    }

    public function test_without_reverb_nothing_is_listened_to(): void
    {
        config(['filament.broadcasting.echo' => null]);
        Store::factory()->for($this->company)->create();
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company));

        $listeners = Livewire::test(ListInventories::class)->instance()->getListeners();
        $this->assertSame([], array_filter(array_keys($listeners), fn (string $k) => str_starts_with($k, 'echo-')));
    }

    public function test_the_page_boots_echo_when_it_is_configured(): void
    {
        $this->echoOn();
        $owner = $this->userWithRole(P::OWNER, $this->company);

        $this->actingAs($owner)->get("/admin/{$this->company->id}/inventories")
            ->assertOk()
            ->assertSee('new window.EchoFactory', false)
            ->assertSee('reverb', false);

        config(['filament.broadcasting.echo' => null]);
        $this->actingAs($owner)->get("/admin/{$this->company->id}/inventories")->assertOk()->assertDontSee('new window.EchoFactory', false);
    }
}
