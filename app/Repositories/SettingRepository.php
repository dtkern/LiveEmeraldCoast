<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Setting;

/**
 * Reads and writes of the settings table.
 */
final class SettingRepository
{
    /**
     * Every stored value, by key.
     *
     * @return array<string, mixed>
     */
    public function allValuesByKey(): array
    {
        return Setting::query()->get(['key', 'value'])
            ->mapWithKeys(fn (Setting $setting): array => [$setting->key => $setting->value])
            ->all();
    }

    public function put(string $key, mixed $value): void
    {
        Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }

    public function forget(string $key): void
    {
        Setting::query()->where('key', $key)->delete();
    }
}
