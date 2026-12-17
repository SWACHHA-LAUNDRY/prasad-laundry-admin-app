<?php

namespace App\Support;

use App\Models\SystemSetting;

class Money
{
    public static function settings(): array
    {
        return [
            'code' => SystemSetting::getValue('currency_code', 'INR'),
            'symbol' => SystemSetting::getValue('currency_symbol', '₹'),
            'locale' => SystemSetting::getValue('currency_locale', 'en-IN'),
            'display_mode' => SystemSetting::getValue('currency_display_mode', 'totals'),
        ];
    }

    public static function format($amount, ?string $mode = null, string $role = 'total'): string
    {
        $settings = self::settings();
        $formatted = number_format((float) $amount, 2, '.', ',');
        $mode = $mode ?: $settings['display_mode'];

        if ($mode === 'note') {
            return $formatted;
        }

        if ($mode === 'lines' || in_array($role, ['total', 'paid'], true)) {
            return $settings['symbol'] . $formatted;
        }

        return $formatted;
    }

    public static function note(): ?string
    {
        $settings = self::settings();
        if ($settings['display_mode'] !== 'note') {
            return null;
        }

        return 'All amounts in ' . $settings['code'];
    }
}
