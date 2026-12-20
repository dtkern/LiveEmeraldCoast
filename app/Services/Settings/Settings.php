<?php

declare(strict_types=1);

namespace App\Services\Settings;

use App\Repositories\SettingRepository;
use Illuminate\Support\Arr;
use InvalidArgumentException;

/**
 * The single reader of site settings. A key the owner saved returns the
 * stored value; any other known key returns its default from
 * `config('lec.settings')`. Stored values are read once per request
 * (the service is scoped) and refreshed by SaveSettingsAction.
 */
final class Settings
{
    /** @var array<string, mixed>|null */
    private ?array $stored = null;

    public function __construct(private readonly SettingRepository $settings) {}

    public function get(string $key): mixed
    {
        $defaults = self::defaults();

        if (! array_key_exists($key, $defaults)) {
            throw new InvalidArgumentException("Unknown setting [{$key}].");
        }

        $stored = $this->stored();

        return array_key_exists($key, $stored) ? $stored[$key] : $defaults[$key];
    }

    /**
     * Every known setting with its current value.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $values = [];

        foreach (array_keys(self::defaults()) as $key) {
            $values[$key] = $this->get($key);
        }

        return $values;
    }

    /**
     * The known keys and their defaults, flattened (`site.name` => …).
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        /** @var array<string, mixed> $settings */
        $settings = config('lec.settings', []);

        return Arr::dot($settings);
    }

    /**
     * Forgets the values read in this request, so the next read sees a save.
     */
    public function refresh(): void
    {
        $this->stored = null;
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        return $this->stored ??= $this->settings->allValuesByKey();
    }
}
