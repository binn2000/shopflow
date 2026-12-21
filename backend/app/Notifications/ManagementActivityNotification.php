<?php

namespace App\Notifications;

/** In-app and live alert for management-relevant store or company activity. */
class ManagementActivityNotification extends ShopflowNotification
{
    /**
     * @param  array<string, int|string|null>  $activityData
     */
    public function __construct(
        private readonly string $activityKind,
        private readonly string $activityTitle,
        private readonly string $activityBody,
        private readonly array $activityData,
        /** @var array<string, int|string|null> */
        private readonly array $activityParams = [],
    ) {}

    public function kind(): string
    {
        return $this->activityKind;
    }

    public function title(): string
    {
        return __($this->activityTitle, $this->activityParams);
    }

    public function body(): string
    {
        return __($this->activityBody, $this->activityParams);
    }

    public function payload(): array
    {
        return $this->activityData;
    }
}
