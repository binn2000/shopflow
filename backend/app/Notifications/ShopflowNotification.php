<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base of every ShopFlow notification (TASK-025, ADR-024).
 *
 * - Always stored for the in-app list (`database`) and pushed live to the user's private channel
 *   (`broadcast`); subclasses add `mail` through {@see $mailed}. FCM push is not wired yet (needs a
 *   Firebase project): adding it later only means returning one more channel from via().
 * - Queued (Redis), tries 3 with backoff. Delivery is at-least-once: a retry after a partial failure may
 *   deliver a duplicate, which is acceptable for informational messages.
 * - The stored payload is {kind, title, body, data}; the app switches on `kind` and uses `data` for
 *   navigation (ids only, nothing sensitive).
 */
abstract class ShopflowNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Send an email as well. */
    protected bool $mailed = false;

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    /** Stable machine name, e.g. `low_stock`. */
    abstract public function kind(): string;

    abstract public function title(): string;

    abstract public function body(): string;

    /**
     * Ids the app needs to open the related screen.
     *
     * @return array<string, int|string|null>
     */
    public function payload(): array
    {
        return [];
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $this->mailed ? ['database', 'broadcast', 'mail'] : ['database', 'broadcast'];
    }

    /** @return array{kind: string, title: string, body: string, data: array<string, int|string|null>} */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind(),
            'title' => $this->title(),
            'body' => $this->body(),
            'data' => $this->payload(),
        ];
    }

    /**
     * The stored row also feeds the admin panel's bell, which lists rows marked `format: filament` and reads
     * their title and body.
     *
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return $this->toArray($notifiable) + ['format' => 'filament', 'duration' => 'persistent', 'icon' => 'heroicon-o-bell'];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->title())->line($this->body());
    }

    /** Event name received by the app on `private-user.{id}`. */
    public function broadcastAs(): string
    {
        return 'notification.created';
    }

    /** `type` field of the broadcast payload (defaults to the class name). */
    public function broadcastType(): string
    {
        return $this->kind();
    }

    /** Private channel of a user: the app subscribes with its bearer token. */
    public static function channelFor(User $user): string
    {
        return "user.{$user->id}";
    }
}
