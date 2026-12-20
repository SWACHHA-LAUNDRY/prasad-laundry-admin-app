<?php

namespace App\Support;

use App\Models\SystemSetting;

class WebsiteContent
{
    public const KEYS = [
        'site_hero_title',
        'site_hero_subtitle',
        'site_about',
        'site_step_1',
        'site_step_2',
        'site_step_3',
        'site_phone',
        'site_email',
        'site_address',
        'site_hours',
        'site_cta_label',
        'site_cta_secondary',
        'site_footer_text',
        'brand_logo_light',
        'brand_logo_dark',
        'brand_favicon',
        'app_min_version',
        'app_force_update',
        'app_update_message',
        'app_store_url',
    ];

    public static function defaults(): array
    {
        return [
            'site_hero_title' => 'Fresh laundry, picked up from home',
            'site_hero_subtitle' => 'SWACHHA Laundry — doorstep pickup and delivery for homes and businesses.',
            'site_about' => 'We handle wash, iron, dry cleaning, and more with care. Retail and commercial clients get clear pricing and reliable turnaround.',
            'site_step_1' => 'Book a pickup from the app or website',
            'site_step_2' => 'We collect, clean, and care for your clothes',
            'site_step_3' => 'Fresh clothes delivered to your door',
            'site_phone' => '',
            'site_email' => 'hello@swachhalaundry.com',
            'site_address' => '',
            'site_hours' => 'Mon–Sat · 9:00 AM – 7:00 PM',
            'site_cta_label' => 'Book a pickup',
            'site_cta_secondary' => 'Sign in',
            'site_footer_text' => 'SWACHHA Laundry',
            // Empty = front-end falls back to packaged /logo-light.png, /logo-dark.png, /favicon.ico
            'brand_logo_light' => '',
            'brand_logo_dark' => '',
            'brand_favicon' => '',
            'app_min_version' => '1.0.0',
            'app_force_update' => '0',
            'app_update_message' => 'Please update SWACHHA Laundry to continue.',
            'app_store_url' => '',
        ];
    }

    public static function all(): array
    {
        $defaults = self::defaults();
        $out = [];
        foreach (self::KEYS as $key) {
            $out[$key] = SystemSetting::getValue($key, $defaults[$key] ?? '');
        }

        return $out;
    }

    public static function seedDefaults(): void
    {
        foreach (self::defaults() as $key => $value) {
            if (SystemSetting::getValue($key, null) === null) {
                SystemSetting::setValue($key, $value);
            }
        }
    }
}
