<?php

namespace App\Listeners;

use App\Events\ManagementActivity;
use App\Models\Store;
use App\Notifications\ManagementActivityNotification;
use App\Notifications\Recipients;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/** Delivers management activity only to report-enabled users in the relevant scope. */
class SendManagementActivityNotification implements ShouldQueue
{
    public int $tries = 3;

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(ManagementActivity $event): void
    {
        if ($event->storeId === null) {
            $recipients = Recipients::forCompany($event->companyId, 'reports.view');
        } else {
            $store = Store::query()->find($event->storeId);
            if ($store === null) {
                return;
            }
            $recipients = Recipients::forStore($store, 'reports.view');
        }

        Notification::send($recipients, new ManagementActivityNotification(
            $event->kind,
            $event->title,
            $event->body,
            $event->data,
            $event->params,
        ));
    }

    public function failed(ManagementActivity $event, Throwable $e): void
    {
        Log::warning('Management activity notification failed', [
            'kind' => $event->kind,
            'company_id' => $event->companyId,
            'store_id' => $event->storeId,
            'error' => $e->getMessage(),
        ]);
    }
}
