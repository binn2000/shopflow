<?php

namespace App\Filament\Concerns;

use App\Models\User;

/**
 * Makes an admin page reload itself when something changes in the stores of the signed-in user (ADR-032).
 * Livewire listens to the same private channels the apps use, through Laravel Echo:
 *
 *   stock.{store}  `stock.changed`     needs inventory.view
 *   store.{store}  `order.*`           needs reports.view
 *
 * A page names what it cares about by overriding listensToStock() / listensToSales(). Channels the user may not join are not asked for
 * (the server would refuse them), so a missing permission never produces failed subscriptions.
 * Without Reverb nothing is listened to and the page keeps its polling.
 */
trait RefreshesLive
{
    /** Refresh when stock of one of the user's stores moves. */
    protected function listensToStock(): bool
    {
        return false;
    }

    /** Refresh when a sale, cancellation or return happens in one of the user's stores. */
    protected function listensToSales(): bool
    {
        return false;
    }

    /** @return array<string, string> */
    public function getListeners(): array
    {
        $listeners = parent::getListeners();
        if (config('filament.broadcasting.echo') === null) {
            return $listeners;
        }

        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null) {
            return $listeners;
        }

        $storeIds = $user->accessibleStores()->limit(50)->pluck('stores.id');
        foreach ($storeIds as $id) {
            if ($this->listensToStock() && $user->can('inventory.view')) {
                $listeners["echo-private:stock.{$id},.stock.changed"] = '$refresh';
            }
            if ($this->listensToSales() && $user->can('reports.view')) {
                foreach (['order.completed', 'order.cancelled', 'order.returned'] as $event) {
                    $listeners["echo-private:store.{$id},.{$event}"] = '$refresh';
                }
            }
        }

        return $listeners;
    }
}
