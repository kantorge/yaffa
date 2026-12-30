<?php

namespace App\Enums;

use Illuminate\Support\Facades\Auth;

/**
 * The look of the app (one stylesheet each, see resources/sass/theme-*.scss) with its color mode
 */
enum Theme: string
{
    case ModernLight = 'modern-light';
    case ModernDark = 'modern-dark';
    case ModernSystem = 'modern-system';
    case ClassicLight = 'classic-light';
    case ClassicDark = 'classic-dark';
    case ClassicSystem = 'classic-system';

    /** Remembers the last choice made in this browser, for the pages shown before logging in */
    public const string COOKIE = 'yaffa_theme';

    public function label(): string
    {
        return match ($this) {
            self::ModernLight => __('Modern light'),
            self::ModernDark => __('Modern dark'),
            self::ModernSystem => __('Modern system'),
            self::ClassicLight => __('Classic light'),
            self::ClassicDark => __('Classic dark'),
            self::ClassicSystem => __('Classic system'),
        };
    }

    /** @return 'modern'|'classic' */
    public function look(): string
    {
        return explode('-', $this->value)[0];
    }

    /** @return 'light'|'dark'|'system' */
    public function mode(): string
    {
        return explode('-', $this->value)[1];
    }

    /**
     * Theme of the page being rendered. Users from before themes existed have none until they choose one.
     */
    public static function current(): self
    {
        $user = Auth::user();
        if ($user) {
            return $user->theme ?? self::ClassicLight;
        }

        $cookie = request()->cookie(self::COOKIE);

        return (is_string($cookie) ? self::tryFrom($cookie) : null) ?? self::ModernSystem;
    }
}
