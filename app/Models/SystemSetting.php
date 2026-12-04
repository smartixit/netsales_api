<?php

namespace App\Models;

use App\Enums\SettingCategory;
use App\Enums\ValueType;
use App\Traits\ExactDateSerialization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Crypt;

/**
 * @property int $setting_id
 * @property SettingCategory $setting_category
 * @property string $setting_key
 * @property ValueType $setting_value_type
 * @property string|null $setting_value
 * @property mixed $typed_value
 */
class SystemSetting extends Model
{
    use ExactDateSerialization;
    use SoftDeletes;

    protected $table = 'system_settings';

    protected $primaryKey = 'setting_id';

    protected $keyType = 'int';

    public $incrementing = true;

    public $timestamps = true;

    protected $fillable = [
        'setting_category',
        'setting_key',
        'setting_value_type',
        'setting_value',
        'setting_desc',
    ];

    protected function casts(): array
    {
        return [
            'setting_category' => SettingCategory::class,
            'setting_value_type' => ValueType::class,
        ];
    }

    // Scopes
    /** @param Builder<SystemSetting> $query */
    /** @param Builder<SystemSetting> $query
     *  @return Builder<SystemSetting>
     */
    public function scopeCategory(Builder $query, SettingCategory|string $category): Builder
    {
        return $query->where('setting_category', $category instanceof SettingCategory ? $category->value : $category);
    }

    /** @param Builder<SystemSetting> $query
     *  @return Builder<SystemSetting>
     */
    public function scopeByKey(Builder $query, string $key): Builder
    {
        return $query->where('setting_key', $key);
    }

    // Accessors
    /** @return Attribute<mixed, mixed> */
    protected function settingValue(): Attribute
    {
        return Attribute::make(
            get: function (mixed $value): mixed {
                if (! $this->isSensitiveSettingKey() || ! is_string($value) || $value === '') {
                    return $value;
                }

                return Crypt::decryptString($value);
            },
            set: function (mixed $value): mixed {
                if (! $this->isSensitiveSettingKey() || ! is_string($value) || $value === '') {
                    return $value;
                }

                return Crypt::encryptString($value);
            }
        );
    }

    private function isSensitiveSettingKey(): bool
    {
        $key = (string) ($this->attributes['setting_key'] ?? '');

        return preg_match('/(?:^|_)(?:password|username|api_token|refresh_token|access_token|client_secret|secret|api_key|device_id)$/i', $key) === 1;
    }

    /** @return Attribute<mixed, mixed> */
    protected function typedValue(): Attribute
    {
        return Attribute::make(
            get: function (): mixed {
                $value = $this->setting_value;
                if ($value === null) {
                    return null;
                }

                return match ($this->setting_value_type) {
                    ValueType::INTEGER => (int) $value,
                    ValueType::DECIMAL => (float) $value,
                    ValueType::BOOLEAN => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                    ValueType::JSON => json_decode((string) $value, true) ?? $value,
                    default => (string) $value,
                };
            }
        );
    }

    // Static Helpers
    public static function getValue(string $key, mixed $default = null): mixed
    {
        if (in_array($key, ['trial_period_days', 'grace_period_days', 'auto_suspend_expired', 'subscription_expiry_alert_days'], true)) {
            return $default;
        }

        $setting = static::query()->byKey($key)->first();

        return $setting ? $setting->typed_value : $default;
    }
}
