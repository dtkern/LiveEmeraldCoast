<?php

declare(strict_types=1);

namespace App\Actions\Page;

use App\Enums\PageKind;
use App\Models\Area;
use App\Models\Beach;
use App\Models\Page;
use App\Models\Town;
use App\Repositories\PageRepository;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The intro page of a town, area or beach: the one it has, else a new draft titled
 * with the subject's name and no sections.
 */
final readonly class OpenIntroPageAction
{
    public function __construct(
        private PageRepository $pages,
        private SavePageAction $savePage,
    ) {}

    public function execute(Model $subject): Page
    {
        if (! $subject instanceof Town && ! $subject instanceof Area && ! $subject instanceof Beach) {
            throw new InvalidArgumentException('Only towns, areas and beaches have an intro page.');
        }

        return $this->pages->findIntroFor($subject) ?? $this->savePage->execute(null, [
            'kind' => PageKind::Intro->value,
            'title' => $subject->name,
            'sections' => [],
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
        ]);
    }
}
