<?php

declare(strict_types=1);

namespace App\Actions\Beach;

use App\Actions\Redirect\SaveRedirectAction;
use App\Events\SiteContentChanged;
use App\Models\Beach;
use App\Repositories\BeachAccessPointRepository;
use App\Repositories\BeachRepository;
use App\Repositories\RedirectRepository;
use App\Services\Seo\SeoMetaBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Folds one beach into another: its access points move (and stay, since the
 * owner chose this), it is hidden, and its address redirects (301) to the
 * other beach. Beaches merged into it earlier now point at the new one.
 */
final readonly class MergeBeachesAction
{
    public const string SELF_MESSAGE = "A beach can't be merged into itself.";

    public const string HIDDEN_MESSAGE = 'Merge into a beach that is shown on the site.';

    public function __construct(
        private BeachRepository $beaches,
        private BeachAccessPointRepository $points,
        private RedirectRepository $redirects,
        private SaveRedirectAction $saveRedirect,
    ) {}

    public function execute(Beach $from, Beach $into): Beach
    {
        if ($from->is($into)) {
            throw ValidationException::withMessages(['into_id' => self::SELF_MESSAGE]);
        }

        if (! $into->is_visible) {
            throw ValidationException::withMessages(['into_id' => self::HIDDEN_MESSAGE]);
        }

        DB::transaction(function () use ($from, $into): void {
            foreach ($this->points->ofBeach($from) as $point) {
                $locked = array_values(array_unique([...($point->locked_fields ?? []), 'beach_id']));
                $this->points->update($point, ['beach_id' => $into->id, 'locked_fields' => $locked]);
            }

            foreach ($this->beaches->mergedInto($from) as $earlier) {
                $this->beaches->update($earlier, ['merged_into_id' => $into->id]);
            }

            $fromPath = '/beaches/'.$from->slug;
            $intoPath = '/beaches/'.$into->slug;

            foreach ($this->redirects->pointingTo([$fromPath, SeoMetaBuilder::canonicalFor($fromPath)]) as $redirect) {
                $this->redirects->update($redirect, ['to_url' => $intoPath]);
            }

            $this->beaches->update($from, ['is_visible' => false, 'merged_into_id' => $into->id]);
            $this->saveRedirect->execute(null, ['from_path' => $fromPath, 'to_url' => $intoPath, 'status_code' => 301]);
        });

        SiteContentChanged::dispatch();

        return $into;
    }
}
