<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class SystemSetting extends Model
{
    protected $fillable = ['setting_key', 'setting_value', 'is_encrypted'];

    protected $casts = [
        'is_encrypted' => 'boolean',
    ];

    public static function getValue(string $key, $default = null)
    {
        $row = static::query()->where('setting_key', $key)->first();
        if (!$row) {
            return $default;
        }

        if ($row->is_encrypted && $row->setting_value) {
            try {
                return Crypt::decryptString($row->setting_value);
            } catch (\Throwable $e) {
                return $default;
            }
        }

        return $row->setting_value ?? $default;
    }

    public static function setValue(string $key, $value, bool $encrypted = false): void
    {
        $stored = $encrypted && $value !== null && $value !== ''
            ? Crypt::encryptString((string) $value)
            : (string) $value;

        static::query()->updateOrCreate(
            ['setting_key' => $key],
            ['setting_value' => $stored, 'is_encrypted' => $encrypted]
        );
    }
}
