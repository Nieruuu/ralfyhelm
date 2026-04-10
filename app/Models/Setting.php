<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    public $timestamps = false;

    protected $fillable = ['key', 'value'];

    public static function get(string $key, mixed $default = null): mixed
    {
        $setting = static::where('key', $key)->first();

        return $setting ? $setting->value : $default;
    }

    public static function set(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    // Alias for backward compatibility
    public static function getByKey(string $key, mixed $default = null): mixed
    {
        return static::get($key, $default);
    }

    public static function setByKey(string $key, mixed $value): void
    {
        static::set($key, $value);
    }
}
