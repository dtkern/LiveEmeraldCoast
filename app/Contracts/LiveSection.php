<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Data\PageContext;
use Filament\Schemas\Components\Component;
use Illuminate\Contracts\View\View;

/**
 * A page-builder section filled from data when the page is shown (towns of
 * an area, beach conditions, events nearby, …). The owner only sets its
 * options; registered in LiveSectionRegistry.
 */
interface LiveSection
{
    public function type(): string;

    public function label(): string;

    /**
     * @return non-empty-list<string> the default first
     */
    public function variants(): array;

    /**
     * @return list<string> the keys of its `data`
     */
    public function fields(): array;

    /**
     * Filament fields for its options, named after fields().
     *
     * @return list<Component>
     */
    public function formSchema(): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function render(array $data, string $variant, PageContext $context): View;
}
