<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class SystemSetting extends Model
{
    use HasUuids;

    public const SHOW_UNSCANNED_EMPLOYEES_ON_MAP = 'show_unscanned_employees_on_map';
    public const WHATSAPP_GROUP_ID = 'whatsapp_group_id';

    protected $guarded = ['id'];

    public static function boolean(string $originId, string $key, bool $default = false): bool
    {
        return self::toBoolean(
            static::where('origin_id', $originId)->where('key', $key)->value('value'),
            $default
        );
    }

    public static function toBoolean($value, bool $default = false): bool
    {
        return $value === null ? $default : filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
