<?php

declare(strict_types=1);

namespace App\Actions\Media;

use App\Enums\MediaSource;
use App\Models\Media;
use App\Repositories\MediaRepository;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Updates a picture's alt text, source and credit; the file never changes.
 */
final class UpdateMediaAction
{
    public function __construct(private readonly MediaRepository $mediaRepository) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(Media $media, array $data): Media
    {
        $data = Arr::only($data, ['alt', 'source', 'license', 'credit', 'credit_url']);

        /** @var array<string, mixed> $validated */
        $validated = Validator::make($data, [
            'alt' => ['nullable', 'string', 'max:200'],
            'source' => ['sometimes', Rule::enum(MediaSource::class)],
            'license' => ['nullable', 'string', 'max:100'],
            'credit' => ['nullable', 'string', 'max:200'],
            'credit_url' => ['nullable', 'url', 'max:255'],
        ])->validate();

        return $this->mediaRepository->update($media, $validated);
    }
}
