<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\PageKind;
use App\Enums\PublishStatus;
use App\Models\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Reads and writes of pages.
 */
final class PageRepository
{
    public function findPublishedBySlug(string $slug): ?Page
    {
        return Page::query()
            ->where('kind', PageKind::Custom)
            ->where('slug', $slug)
            ->where('status', PublishStatus::Published)
            ->first();
    }

    public function home(): ?Page
    {
        return Page::query()->where('kind', PageKind::Home)->first();
    }

    public function findIntroFor(Model $subject): ?Page
    {
        return Page::query()
            ->where('kind', PageKind::Intro)
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->first();
    }

    /**
     * Published custom pages the owner put in the menu, in menu order.
     *
     * @return Collection<int, Page>
     */
    public function navigationPages(): Collection
    {
        return Page::query()
            ->where('kind', PageKind::Custom)
            ->where('status', PublishStatus::Published)
            ->where('show_in_nav', true)
            ->orderBy('nav_position')
            ->orderBy('title')
            ->get();
    }

    /**
     * Published custom pages that search engines may list.
     *
     * @return Collection<int, Page>
     */
    public function publishedIndexable(): Collection
    {
        return Page::query()
            ->where('kind', PageKind::Custom)
            ->where('status', PublishStatus::Published)
            ->where('noindex', false)
            ->orderBy('id')
            ->get();
    }

    /**
     * The intro pages of one kind of subject (`town`, `area`), by subject id.
     *
     * @return Collection<int, Page>
     */
    public function introPagesOf(string $subjectType): Collection
    {
        return Page::query()
            ->where('kind', PageKind::Intro)
            ->where('subject_type', $subjectType)
            ->get()
            ->keyBy('subject_id');
    }

    public function slugIsTaken(string $slug, ?int $exceptId = null): bool
    {
        return Page::query()->where('slug', $slug)->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))->exists();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Page
    {
        return Page::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Page $page, array $attributes): Page
    {
        $page->fill($attributes)->save();

        return $page;
    }

    public function delete(Page $page): void
    {
        $page->delete();
    }
}
