<?php

namespace App\Filament\Concerns;

use Illuminate\Support\Str;

/**
 * Admin panel texts follow the signed-in user's language (ADR-034): resource names, navigation labels
 * and titles are written in English in the classes and translated through `lang/vi.json`.
 */
trait TranslatesResourceLabels
{
    public static function getModelLabel(): string
    {
        return __(parent::getModelLabel());
    }

    public static function getPluralModelLabel(): string
    {
        return __(static::$pluralModelLabel ?? Str::plural(parent::getModelLabel()));
    }

    public static function getNavigationLabel(): string
    {
        return static::$navigationLabel !== null
            ? __(static::$navigationLabel)
            : static::getTitleCasePluralModelLabel();
    }

    public static function getTitleCaseModelLabel(): string
    {
        return app()->getLocale() === 'en'
            ? parent::getTitleCaseModelLabel()
            : self::upperFirst(static::getModelLabel());
    }

    public static function getTitleCasePluralModelLabel(): string
    {
        return app()->getLocale() === 'en'
            ? parent::getTitleCasePluralModelLabel()
            : self::upperFirst(static::getPluralModelLabel());
    }

    /** Vietnamese is not title-cased word by word: only the first letter is a capital. */
    private static function upperFirst(string $text): string
    {
        return mb_strtoupper(mb_substr($text, 0, 1)).mb_substr($text, 1);
    }
}
