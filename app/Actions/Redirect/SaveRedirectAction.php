<?php

declare(strict_types=1);

namespace App\Actions\Redirect;

use App\Models\Redirect;
use App\Repositories\RedirectRepository;
use App\Services\Seo\SeoMetaBuilder;
use App\Support\SitePath;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates a redirect. `from_path` is stored normalized
 * (SitePath); the target is a site path or an http(s) URL. Refused: a source
 * the site needs (the home page, the sitemap, robots, the dashboard and
 * other technical addresses), a redirect to itself, and chains or loops
 * (the target already redirects, or another redirect points to the source).
 */
final readonly class SaveRedirectAction
{
    public const string SELF_MESSAGE = "A redirect can't point to itself.";

    public const string CHAIN_MESSAGE = 'That address already redirects somewhere else. Point to the final address instead.';

    public const string POINTED_TO_MESSAGE = 'Another redirect points to this address. Point that one to the final address instead.';

    public const string RESERVED_MESSAGE = 'This address is used by the site. Choose another.';

    /** @var list<string> */
    private const array RESERVED_PATHS = ['/', '/sitemap.xml', '/robots.txt', '/favicon.ico'];

    /** @var list<string> */
    private const array RESERVED_FIRST_SEGMENTS = ['admin', 'livewire', 'storage', 'build', 'css', 'js', 'fonts', 'preview', 'up', 'filament'];

    public function __construct(private RedirectRepository $redirects) {}

    /**
     * @param  array<string, mixed>  $data  from_path, to_url, status_code
     */
    public function execute(?Redirect $redirect, array $data): Redirect
    {
        /** @var array{from_path: string, to_url: string, status_code: int|string} $validated */
        $validated = Validator::make([
            'from_path' => is_string($data['from_path'] ?? null) ? trim($data['from_path']) : null,
            'to_url' => is_string($data['to_url'] ?? null) ? trim($data['to_url']) : null,
            'status_code' => $data['status_code'] ?? 301,
        ], [
            'from_path' => ['required', 'string', 'max:255', 'starts_with:/', 'not_regex:/[?#\s]/'],
            'to_url' => ['required', 'string', 'max:500', 'regex:#^(/(?!/)|https?://)#i'],
            'status_code' => ['required', 'integer', Rule::in([301, 302])],
        ], [
            'from_path.starts_with' => 'Start the old address with / (for example /old-page).',
            'from_path.not_regex' => 'Use the address without spaces, ? or #.',
            'to_url.regex' => 'Enter an address on this site starting with /, or a full address starting with https://.',
        ])->validate();

        $from = SitePath::normalize($validated['from_path']);
        $target = $validated['to_url'];
        $targetPath = SitePath::ofTarget($target);

        if (in_array($from, self::RESERVED_PATHS, true) || in_array(explode('/', $from)[1] ?? '', self::RESERVED_FIRST_SEGMENTS, true)) {
            throw ValidationException::withMessages(['from_path' => self::RESERVED_MESSAGE]);
        }

        if ($this->redirects->findByFromPath($from, $redirect?->id) !== null) {
            throw ValidationException::withMessages(['from_path' => 'A redirect from this address already exists.']);
        }

        if ($targetPath === $from) {
            throw ValidationException::withMessages(['to_url' => self::SELF_MESSAGE]);
        }

        if ($targetPath !== null && $this->redirects->findByFromPath($targetPath, $redirect?->id) !== null) {
            throw ValidationException::withMessages(['to_url' => self::CHAIN_MESSAGE]);
        }

        if ($this->redirects->pointsTo([$from, SeoMetaBuilder::canonicalFor($from)], $redirect?->id)) {
            throw ValidationException::withMessages(['from_path' => self::POINTED_TO_MESSAGE]);
        }

        $attributes = [
            'from_path' => $from,
            'to_url' => str_starts_with($target, '/') ? $targetPath : $target,
            'status_code' => (int) $validated['status_code'],
        ];

        return $redirect === null ? $this->redirects->create($attributes) : $this->redirects->update($redirect, $attributes);
    }
}
