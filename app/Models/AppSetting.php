<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Small encrypted key/value store for instance-level secrets generated at runtime
 * (VAPID keys, webhook token...), so Docker users don't have to edit their .env.
 */
class AppSetting extends Model
{
    protected $fillable = [
        'key',
        'value',
    ];

    protected $hidden = [
        'value',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'encrypted',
        ];
    }

    public static function getValue(string $key, ?string $default = null): ?string
    {
        return static::where('key', $key)->first()?->value ?? $default;
    }

    public static function putValue(string $key, ?string $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /**
     * Return the stored value, creating it with the given callback on first access.
     */
    public static function getOrCreate(string $key, callable $generator): string
    {
        $value = static::getValue($key);

        if ($value === null) {
            $value = (string) $generator();
            static::putValue($key, $value);
        }

        return $value;
    }
}
