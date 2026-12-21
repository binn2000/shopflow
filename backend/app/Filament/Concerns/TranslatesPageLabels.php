<?php

namespace App\Filament\Concerns;

use Illuminate\Contracts\Support\Htmlable;

/** Same as {@see TranslatesResourceLabels}, for custom admin pages. */
trait TranslatesPageLabels
{
    public static function getNavigationLabel(): string|Htmlable
    {
        return __((string) parent::getNavigationLabel());
    }

    public function getTitle(): string|Htmlable
    {
        return __((string) parent::getTitle());
    }
}
