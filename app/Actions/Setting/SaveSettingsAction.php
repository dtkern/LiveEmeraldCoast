<?php

declare(strict_types=1);

namespace App\Actions\Setting;

use App\Enums\AffiliateProgram;
use App\Events\SiteContentChanged;
use App\Repositories\SettingRepository;
use App\Services\Affiliates\LinkPattern;
use App\Services\Settings\Settings;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as ValidatorInstance;
use InvalidArgumentException;

/**
 * Saves site settings the owner changed. Only known keys (those of
 * `config('lec.settings')`); a value equal to its default removes the row,
 * so a default changed in a later deploy applies again.
 */
final class SaveSettingsAction
{
    /**
     * Validation per key; keys not listed take any value.
     *
     * @var array<string, list<string>>
     */
    private const array RULES = [
        'site.name' => ['required', 'string', 'max:80'],
        'site.contact_email' => ['nullable', 'email', 'max:255'],
        'site.default_town_slug' => ['required', 'string', 'max:140'],
        'seo.title_suffix' => ['nullable', 'string', 'max:40'],
        'seo.default_og_media_id' => ['nullable', 'integer'],
        'seo.noindex_all' => ['boolean'],
        'social.facebook' => ['nullable', 'url:https', 'max:255'],
        'social.instagram' => ['nullable', 'url:https', 'max:255'],
        'social.x' => ['nullable', 'url:https', 'max:255'],
        'social.tiktok' => ['nullable', 'url:https', 'max:255'],
        'social.youtube' => ['nullable', 'url:https', 'max:255'],
        'social.pinterest' => ['nullable', 'url:https', 'max:255'],
        'social.linkedin' => ['nullable', 'url:https', 'max:255'],
        'affiliates.booking.pattern' => ['nullable', 'string', 'max:2000'],
        'affiliates.booking.on' => ['boolean'],
        'affiliates.expedia.pattern' => ['nullable', 'string', 'max:2000'],
        'affiliates.expedia.on' => ['boolean'],
        'affiliates.getyourguide.pattern' => ['nullable', 'string', 'max:2000'],
        'affiliates.getyourguide.on' => ['boolean'],
        'google_places.on' => ['boolean'],
        'google_places.monthly_cap' => ['integer', 'min:0', 'max:1000000'],
        'newsletter.on' => ['boolean'],
        'newsletter.build_time' => ['required', 'string', 'regex:/^([01]\\d|2[0-3]):[0-5]\\d$/'],
        'newsletter.send_time' => ['required', 'string', 'regex:/^([01]\\d|2[0-3]):[0-5]\\d$/'],
        'newsletter.postal_address' => ['nullable', 'string', 'max:200'],
    ];

    public function __construct(
        private readonly SettingRepository $settingRepository,
        private readonly Settings $settings,
    ) {}

    /**
     * @param  array<string, mixed>  $values  by dotted key
     */
    public function execute(array $values): void
    {
        $defaults = Settings::defaults();

        foreach (array_keys($values) as $key) {
            if (! array_key_exists($key, $defaults)) {
                throw new InvalidArgumentException("Unknown setting [{$key}].");
            }
        }

        $rules = [];
        $data = [];

        foreach ($values as $key => $value) {
            $field = str_replace('.', '__', $key);
            $data[$field] = $value === '' ? null : $value;
            $rules[$field] = self::rulesFor($key);
        }

        $validator = Validator::make($data, $rules);
        $validator->setAttributeNames(array_map(
            fn (string $field): string => str_replace(['__', '_'], ' ', $field),
            array_combine(array_keys($rules), array_keys($rules)),
        ));

        $validator->after(fn (ValidatorInstance $validator) => $this->checkAffiliates($validator, $data));

        if ($validator->fails()) {
            $errors = [];

            foreach ($validator->errors()->messages() as $field => $messages) {
                $errors[str_replace('__', '.', $field)] = $messages;
            }

            throw ValidationException::withMessages($errors);
        }

        foreach ($data as $field => $value) {
            $key = str_replace('__', '.', $field);
            $value = $this->cast($key, $value);

            if ($value === $defaults[$key]) {
                $this->settingRepository->forget($key);

                continue;
            }

            $this->settingRepository->put($key, $value);
        }

        $this->settings->refresh();
        SiteContentChanged::dispatch();
    }

    /**
     * An affiliate pattern must be an https link to one of its program's
     * hosts, and a program is switched on only with a pattern (the one
     * saved now, else the one on file).
     *
     * @param  array<string, mixed>  $data  by field (`affiliates__booking__on`)
     */
    private function checkAffiliates(ValidatorInstance $validator, array $data): void
    {
        foreach (AffiliateProgram::cases() as $program) {
            $key = $program->settingKey();
            $patternField = str_replace('.', '__', "{$key}.pattern");
            $onField = str_replace('.', '__', "{$key}.on");

            if (! array_key_exists($patternField, $data) && ! array_key_exists($onField, $data)) {
                continue;
            }

            $pattern = array_key_exists($patternField, $data) ? $data[$patternField] : $this->settings->get("{$key}.pattern");
            $on = array_key_exists($onField, $data) ? (bool) $data[$onField] : $this->settings->get("{$key}.on") === true;
            $problem = is_string($pattern) ? LinkPattern::problem($program, $pattern) : null;

            if (array_key_exists($patternField, $data) && $problem !== null) {
                $validator->errors()->add($patternField, $problem);
            }

            if ($on && ! (is_string($pattern) && $pattern !== '')) {
                $validator->errors()->add($onField, "Paste a link from {$program->label()} before switching it on.");
            }
        }
    }

    /**
     * @return list<string>
     */
    private static function rulesFor(string $key): array
    {
        if (str_starts_with($key, 'pictures.category.')) {
            return ['nullable', 'integer', 'exists:media,id'];
        }

        return self::RULES[$key] ?? [];
    }

    private function cast(string $key, mixed $value): mixed
    {
        $rules = self::rulesFor($key);

        return match (true) {
            $value === null => null,
            in_array('boolean', $rules, true) => (bool) $value,
            in_array('integer', $rules, true) => (int) $value,
            default => $value,
        };
    }
}
