<?php

namespace App\Models;

use App\Models\Concerns\Trashable;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use Trashable;

    protected $fillable = ['key', 'value', 'type', 'description'];

    protected static ?array $cache = null;

    public static function get(string $key, $default = null)
    {
        $settings = static::loadAll();

        if (!isset($settings[$key])) {
            return $default;
        }

        $setting = $settings[$key];

        return match ($setting->type) {
            'boolean' => filter_var($setting->value, FILTER_VALIDATE_BOOLEAN),
            'integer' => (int) $setting->value,
            'json' => json_decode($setting->value, true),
            default => $setting->value,
        };
    }

    /**
     * Public link for a file setting such as church_logo. These are stored as
     * '/storage/<path>' on the church's public disk; build the link through the
     * disk so it reaches the church's own files. Full URLs pass through.
     */
    public static function fileUrl(string $key): ?string
    {
        $value = static::get($key);

        if (! is_string($value) || $value === '') {
            return null;
        }

        if (filter_var($value, FILTER_VALIDATE_URL)) {
            return $value;
        }

        return \Illuminate\Support\Facades\Storage::disk('public')->url(
            \Illuminate\Support\Str::after($value, '/storage/')
        );
    }

    public static function set(string $key, $value, string $type = 'string'): void
    {
        $storeValue = is_array($value) ? json_encode($value) : (string) $value;

        static::updateOrCreate(
            ['key' => $key],
            ['value' => $storeValue, 'type' => $type]
        );

        static::$cache = null;
    }

    public static function loadAll(): array
    {
        if (static::$cache === null) {
            try {
                static::$cache = static::all()->keyBy('key')->all();
            } catch (\Throwable $e) {
                return [];
            }
        }

        return static::$cache;
    }

    public static function clearCache(): void
    {
        static::$cache = null;
    }

    public function restoreProblem(): ?string
    {
        return static::where('key', $this->key)->exists() ? 'This setting has been set again since.' : null;
    }
}
