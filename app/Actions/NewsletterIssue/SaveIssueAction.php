<?php

declare(strict_types=1);

namespace App\Actions\NewsletterIssue;

use App\Models\NewsletterIssue;
use App\Models\NewsletterIssueArea;
use App\Repositories\AreaRepository;
use App\Repositories\NewsletterIssueRepository;
use App\Repositories\PlaceRepository;
use App\Services\Content\HtmlSanitizer;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Saves what the owner writes into an issue: the note for everyone and its
 * photo, the optional subject, and per area a note, a photo and a pinned
 * place. Notes are cleaned like any editor text. A pin goes first among the
 * area's places at once (the rest of the picks stay; nothing is rebuilt).
 * Once the issue is sending or over, nothing can change.
 */
final readonly class SaveIssueAction
{
    public function __construct(
        private NewsletterIssueRepository $issues,
        private AreaRepository $areas,
        private PlaceRepository $places,
        private HtmlSanitizer $sanitizer,
    ) {}

    /**
     * @param  array<string, mixed>  $data  note_html, note_media_id, subject_override, and areas: {area id: {note_html, note_media_id, pinned_place_id}}
     */
    public function execute(NewsletterIssue $issue, array $data): NewsletterIssue
    {
        if ($issue->status->isClosed()) {
            throw new DomainException("The issue for {$issue->sends_on->toDateString()} is {$issue->status->label()} and can no longer be changed.");
        }

        $validated = Validator::make($data, [
            'note_html' => ['nullable', 'string', 'max:20000'],
            'note_media_id' => ['nullable', 'integer', 'exists:media,id'],
            'subject_override' => ['nullable', 'string', 'max:150'],
            'areas' => ['nullable', 'array'],
            'areas.*.note_html' => ['nullable', 'string', 'max:20000'],
            'areas.*.note_media_id' => ['nullable', 'integer', 'exists:media,id'],
            'areas.*.pinned_place_id' => ['nullable', 'integer'],
        ])->validate();

        $rows = $this->issues->areaRows($issue)->keyBy('area_id');
        $areas = is_array($validated['areas'] ?? null) ? $validated['areas'] : [];
        $this->checkPins($rows->all(), $areas);

        return DB::transaction(function () use ($issue, $validated, $rows, $areas): NewsletterIssue {
            foreach ($areas as $areaId => $values) {
                $row = $rows->get((int) $areaId);

                if ($row instanceof NewsletterIssueArea && is_array($values)) {
                    $this->saveArea($row, $values);
                }
            }

            $subject = trim((string) ($validated['subject_override'] ?? ''));

            return $this->issues->update($issue, [
                'note_html' => $this->sanitizer->clean($validated['note_html'] ?? null),
                'note_media_id' => self::id($validated['note_media_id'] ?? null),
                'subject_override' => $subject === '' ? null : $subject,
            ]);
        });
    }

    /**
     * @param  array<mixed>  $values
     */
    private function saveArea(NewsletterIssueArea $row, array $values): void
    {
        $pin = self::id($values['pinned_place_id'] ?? null);
        $placeIds = $row->placeIds();

        if ($pin !== null && $pin !== $row->pinned_place_id) {
            $others = array_values(array_diff($placeIds, [$pin, $row->pinned_place_id ?? 0]));
            $placeIds = array_slice([$pin, ...$others], 0, max(3, count($placeIds)));
        }

        $this->issues->updateArea($row, [
            'note_html' => $this->sanitizer->clean(is_string($values['note_html'] ?? null) ? $values['note_html'] : null),
            'note_media_id' => self::id($values['note_media_id'] ?? null),
            'pinned_place_id' => $pin,
            'place_ids' => $placeIds,
        ]);
    }

    /**
     * Every pin must be a listed place in its area's towns.
     *
     * @param  array<int, NewsletterIssueArea>  $rows
     * @param  array<mixed>  $areas
     */
    private function checkPins(array $rows, array $areas): void
    {
        $errors = [];

        foreach ($areas as $areaId => $values) {
            $pin = is_array($values) ? self::id($values['pinned_place_id'] ?? null) : null;
            $row = $rows[(int) $areaId] ?? null;

            if ($pin !== null && $row !== null && ! $this->places->isListedInTowns($pin, $this->areas->townIdsOf($row->area))) {
                $errors["areas.{$areaId}.pinned_place_id"] = "Choose a place in {$row->area->name}'s towns.";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private static function id(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }
}
