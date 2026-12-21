<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Redirect;
use Illuminate\Database\Eloquent\Collection;

final class RedirectRepository
{
    public function findByFromPath(string $path, ?int $exceptId = null): ?Redirect
    {
        return Redirect::query()->where('from_path', $path)->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))->first();
    }

    /**
     * Whether another redirect points to the path (as a site path or a URL on this site).
     *
     * @param  list<string>  $targets
     */
    public function pointsTo(array $targets, ?int $exceptId = null): bool
    {
        return Redirect::query()->whereIn('to_url', $targets)->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))->exists();
    }

    public function recordHit(Redirect $redirect): void
    {
        Redirect::query()->whereKey($redirect->id)->incrementEach(['hits' => 1], ['last_hit_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Redirect
    {
        return Redirect::query()->create($attributes);
    }

    /**
     * The redirects whose target is one of the given addresses.
     *
     * @param  list<string>  $targets
     * @return Collection<int, Redirect>
     */
    public function pointingTo(array $targets): Collection
    {
        return Redirect::query()->whereIn('to_url', $targets)->get();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Redirect $redirect, array $attributes): Redirect
    {
        $redirect->update($attributes);

        return $redirect;
    }

    public function delete(Redirect $redirect): void
    {
        $redirect->delete();
    }
}
