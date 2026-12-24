<?php

declare(strict_types=1);

namespace App\Services\Sources\Wikimedia;

use App\Actions\Media\StoreRemotePictureAction;
use App\Contracts\Importer;
use App\Data\CommonsImage;
use App\Data\ImportResult;
use App\Enums\ImportSource;
use App\Enums\MediaSource;
use App\Events\SiteContentChanged;
use App\Exceptions\SourceException;
use App\Models\Beach;
use App\Models\Place;
use App\Models\Town;
use App\Repositories\BeachRepository;
use App\Repositories\PlaceRepository;
use App\Repositories\TownRepository;

/**
 * Pictures from Wikimedia Commons for towns, beaches and places that have
 * a Wikidata id and no picture: up to PER_RUN a run (towns, then beaches,
 * then places), each looked up again at most every RECHECK_DAYS. Only free
 * licenses are used (CC0, public domain, CC BY, CC BY-SA); the picture is
 * stored with its credit "{author}, {license}, via Wikimedia Commons" and
 * its file page, and becomes the subject's picture without locking it, so
 * the owner's or a member's photo still replaces it.
 */
final readonly class WikimediaPicturesImporter implements Importer
{
    public const int PER_RUN = 40;

    public const int RECHECK_DAYS = 30;

    private const int MAX_WARNINGS = 20;

    public function __construct(
        private WikimediaClient $client,
        private StoreRemotePictureAction $storeRemotePicture,
        private TownRepository $towns,
        private BeachRepository $beaches,
        private PlaceRepository $places,
    ) {}

    public function source(): ImportSource
    {
        return ImportSource::WikimediaPictures;
    }

    public function import(): ImportResult
    {
        $created = 0;
        $unchanged = 0;
        $warnings = [];

        foreach ($this->subjects() as $subject) {
            $file = $this->client->pictureFile((string) $subject->wikidata);
            $image = $file === null ? null : $this->client->image($file);
            $problem = match (true) {
                $file === null => null,
                $image === null => "Skipped File:{$file} for {$subject->name}: Commons has no such file.",
                ! self::acceptsLicense($image->license) => "Skipped File:{$file} for {$subject->name}: its license ({$image->license}) is not one we can use.",
                $image->artist === '' && self::requiresAuthor($image->license) => "Skipped File:{$file} for {$subject->name}: it names no author to credit ({$image->license}).",
                default => null,
            };
            $mediaId = null;

            if ($image !== null && $problem === null) {
                try {
                    $mediaId = $this->store($image, $subject->name);
                } catch (SourceException $exception) {
                    $problem = "Skipped File:{$file} for {$subject->name}: {$exception->getMessage()}";
                }
            }

            $this->save($subject, $mediaId === null ? [] : ['main_media_id' => $mediaId]);

            if ($mediaId !== null) {
                $created++;
            } else {
                $unchanged++;
            }

            if ($problem !== null && count($warnings) < self::MAX_WARNINGS) {
                $warnings[] = $problem;
            }
        }

        if ($created > 0) {
            SiteContentChanged::dispatch();
        }

        return new ImportResult(created: $created, unchanged: $unchanged, warnings: $warnings);
    }

    /**
     * CC0, public domain, and CC BY or CC BY-SA of any version (ported
     * versions too); never NC, ND or anything unknown.
     */
    public static function acceptsLicense(string $license): bool
    {
        return preg_match('/^(CC0( 1\.0)?|Public domain|CC BY(-SA)? \d(\.\d)?( [a-z]{2,3})?)$/i', trim($license)) === 1;
    }

    /** CC BY and BY-SA ask for the author's name; CC0 and public domain don't. */
    public static function requiresAuthor(string $license): bool
    {
        return str_starts_with(strtoupper(trim($license)), 'CC BY');
    }

    /**
     * @return list<Town|Beach|Place>
     */
    private function subjects(): array
    {
        $before = now()->subDays(self::RECHECK_DAYS);
        $subjects = [...$this->towns->needingWikimediaPicture($before, self::PER_RUN)->all()];
        $subjects = [...$subjects, ...$this->beaches->needingWikimediaPicture($before, self::PER_RUN - count($subjects))->all()];

        return [...$subjects, ...$this->places->needingWikimediaPicture($before, self::PER_RUN - count($subjects))->all()];
    }

    /**
     * @throws SourceException
     */
    private function store(CommonsImage $image, string $alt): int
    {
        $credit = ($image->artist === '' ? '' : "{$image->artist}, ")."{$image->license}, via Wikimedia Commons";

        return $this->storeRemotePicture->execute($image->thumbUrl, MediaSource::Wikimedia, $image->license, $credit, $image->pageUrl, $alt)->id;
    }

    /**
     * @param  array<string, int>  $attributes
     */
    private function save(Town|Beach|Place $subject, array $attributes): void
    {
        $attributes = [...$attributes, 'wikimedia_checked_at' => now()];

        match (true) {
            $subject instanceof Town => $this->towns->update($subject, $attributes),
            $subject instanceof Beach => $this->beaches->update($subject, $attributes),
            default => $this->places->update($subject, $attributes),
        };
    }
}
