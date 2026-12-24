<?php

declare(strict_types=1);

use App\Actions\PlaceReport\ConfirmPlaceClosedAction;
use App\Actions\PlaceReport\DismissPlaceReportsAction;
use App\Actions\PlaceReport\ReportPlaceAction;
use App\Enums\PlaceKind;
use App\Enums\PlaceReportReason;
use App\Enums\PlaceReportStatus;
use App\Filament\Admin\Resources\PlaceReports\Pages\ListPlaceReports;
use App\Filament\Admin\Resources\PlaceReports\PlaceReportResource;
use App\Models\Place;
use App\Models\PlaceReport;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

function reportFrom(string $ip, Place $place, array $data = ['reason' => 'closed']): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])->post("/places/{$place->slug}/report", $data);
}

it('hides a place after three closed reports from three visitors', function (): void {
    $place = Place::factory()->create();
    foreach (['10.0.0.1', '10.0.0.1', '10.0.0.2'] as $ip) {
        reportFrom($ip, $place)->assertSessionHas('status', "Thanks! We'll take a look.");
    }
    expect($place->fresh()->hidden_by_reports_at)->toBeNull()
        ->and(PlaceReport::count())->toBe(2);
    reportFrom('10.0.0.3', $place)->assertRedirect('/eat');
    expect($place->fresh()->hidden_by_reports_at)->not->toBeNull();
    $this->get("/places/{$place->slug}")->assertNotFound();
    expect(PlaceReport::pluck('reporter_hash')->every(fn ($h) => strlen($h) === 64 && ! str_contains($h, '10.0.0')))->toBeTrue();
});

it('counts only closed reports toward hiding', function (): void {
    $place = Place::factory()->create();
    reportFrom('10.0.0.1', $place, ['reason' => 'wrong_hours'])->assertRedirect("/places/{$place->slug}#report");
    reportFrom('10.0.0.2', $place, ['reason' => 'wrong_location', 'note' => 'It moved to Main St.']);
    reportFrom('10.0.0.3', $place, ['reason' => 'closed']);

    expect($place->fresh()->hidden_by_reports_at)->toBeNull()
        ->and(PlaceReport::where('reason', 'wrong_location')->value('note'))->toBe('It moved to Main St.');
});

it('shows the place again when the owner keeps it, and hides it for good when the owner confirms', function (): void {
    $kept = Place::factory()->create();
    $closed = Place::factory()->create();
    foreach (['10.0.0.1', '10.0.0.2', '10.0.0.3'] as $ip) {
        reportFrom($ip, $kept);
        reportFrom($ip, $closed);
    }
    expect($kept->fresh()->hidden_by_reports_at)->not->toBeNull();

    app(DismissPlaceReportsAction::class)->execute($kept->fresh());
    app(ConfirmPlaceClosedAction::class)->execute($closed->fresh());

    $this->get("/places/{$kept->slug}")->assertOk();
    $this->get("/places/{$closed->slug}")->assertNotFound();
    expect(PlaceReport::where('place_id', $kept->id)->pluck('status')->unique()->all())->toBe([PlaceReportStatus::Dismissed])
        ->and(PlaceReport::where('place_id', $closed->id)->pluck('status')->unique()->all())->toBe([PlaceReportStatus::Confirmed])
        ->and($closed->fresh())->is_visible->toBeFalse()->hidden_by_reports_at->toBeNull()
        ->and($closed->fresh()->locked_fields)->toContain('is_visible')
        ->and(PlaceReport::whereNull('resolved_at')->count())->toBe(0);
});

it('limits reports to three a minute', function (): void {
    $place = Place::factory()->create();
    foreach (['closed', 'wrong_hours', 'wrong_location'] as $reason) {
        reportFrom('10.0.0.9', $place, ['reason' => $reason])->assertRedirect();
    }
    reportFrom('10.0.0.9', $place, ['reason' => 'other'])->assertStatus(429);
});

it('counts the addresses of one IPv6 network as one visitor', function (): void {
    $place = Place::factory()->create();
    foreach (['2001:db8:1:2::1', '2001:db8:1:2::ffff', '2001:db8:1:2:abcd::5', '10.0.0.1'] as $ip) {
        reportFrom($ip, $place)->assertRedirect("/places/{$place->slug}#report");
    }

    expect($place->fresh()->hidden_by_reports_at)->toBeNull()
        ->and(PlaceReport::count())->toBe(2);
});

it('limits reports to three a minute per IPv6 network', function (): void {
    $place = Place::factory()->create();
    foreach (['closed' => '2001:db8:1:2::1', 'wrong_hours' => '2001:db8:1:2::2', 'wrong_location' => '2001:db8:1:2::3'] as $reason => $ip) {
        reportFrom($ip, $place, ['reason' => $reason])->assertRedirect();
    }

    reportFrom('2001:db8:1:2::4', $place, ['reason' => 'other'])->assertStatus(429);
    reportFrom('2001:db8:1:3::1', $place, ['reason' => 'other'])->assertRedirect();
});

it('keeps its own limit apart from other limited forms', function (): void {
    Route::post('/_test/limited', fn (): string => 'ok')->middleware('throttle:3,1');
    $place = Place::factory()->create();
    foreach (range(1, 3) as $ignored) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])->post('/_test/limited')->assertOk();
    }

    reportFrom('10.0.0.9', $place)->assertRedirect("/places/{$place->slug}#report");
});

it('does not let the visitors whose reports the owner dismissed hide the place again', function (): void {
    $place = Place::factory()->create();
    foreach (['10.0.0.1', '10.0.0.2', '10.0.0.3'] as $ip) {
        reportFrom($ip, $place);
    }
    app(DismissPlaceReportsAction::class)->execute($place->fresh());

    foreach (['10.0.0.1', '10.0.0.2', '10.0.0.3'] as $ip) {
        reportFrom($ip, $place);
    }
    expect($place->fresh()->hidden_by_reports_at)->toBeNull();

    foreach (['10.0.0.4', '10.0.0.5', '10.0.0.6'] as $ip) {
        reportFrom($ip, $place);
    }
    expect($place->fresh()->hidden_by_reports_at)->not->toBeNull();
});

it('thanks a bot that fills the hidden field without storing anything', function (): void {
    $place = Place::factory()->create();
    reportFrom('10.0.0.1', $place, ['reason' => 'closed', 'website' => 'https://spam.example'])
        ->assertSessionHas('status', "Thanks! We'll take a look.");

    expect(PlaceReport::count())->toBe(0);
});

it('refuses a report without a known reason or with a long note', function (array $data, string $field): void {
    reportFrom('10.0.0.1', Place::factory()->create(), $data)->assertSessionHasErrors($field);

    expect(PlaceReport::count())->toBe(0);
})->with([
    'no reason' => [[], 'reason'],
    'unknown reason' => [['reason' => 'rude'], 'reason'],
    'long note' => [['reason' => 'other', 'note' => str_repeat('a', 501)], 'note'],
]);

it('answers 404 for a report on a place that is not listed', function (): void {
    reportFrom('10.0.0.1', Place::factory()->create(['is_visible' => false]))->assertNotFound();
});

it('returns the reporter\'s open report instead of adding another', function (): void {
    $place = Place::factory()->create();
    $first = app(ReportPlaceAction::class)->execute($place, PlaceReportReason::WrongHours, null, str_repeat('a', 64));
    $again = app(ReportPlaceAction::class)->execute($place, PlaceReportReason::WrongHours, 'Closes at 9', str_repeat('a', 64));

    expect($again->is($first))->toBeTrue()->and(PlaceReport::count())->toBe(1);
});

it('keeps an owner-confirmed closing through the next import', function (): void {
    $place = Place::factory()->create();
    app(ConfirmPlaceClosedAction::class)->execute($place);

    expect($place->fresh()->locked_fields)->toContain('is_visible');
});

it('shows the report form and the claim link on the place page', function (): void {
    $place = Place::factory()->kind(PlaceKind::Hotel)->create();

    $this->get("/places/{$place->slug}")->assertOk()
        ->assertSee('Report a problem')
        ->assertSee('It\'s closed for good')->assertSee('The hours are wrong')->assertSee('It\'s in the wrong place on the map')->assertSee('Something else')
        ->assertSee('action="'.route('places.report', $place->slug).'"', false)
        ->assertSee('Send report')
        ->assertSee('Is this your business?')
        ->assertSee('href="'.url("/account/places/claim/{$place->slug}").'"', false);
});

it('shows the owner each open report with its note', function (): void {
    $place = Place::factory()->create();
    PlaceReport::factory()->create(['place_id' => $place->id, 'reason' => PlaceReportReason::Other, 'note' => 'Old news', 'status' => PlaceReportStatus::Dismissed]);
    reportFrom('10.0.0.1', $place, ['reason' => 'wrong_location', 'note' => 'It moved to Main St.']);
    reportFrom('10.0.0.2', $place, ['reason' => 'other', 'note' => '<b>New owners</b>']);
    reportFrom('10.0.0.3', $place, ['reason' => 'wrong_hours']);

    $this->actingAs(User::factory()->owner()->create());
    Livewire::test(ListPlaceReports::class)
        ->mountTableAction('reports', $place)
        ->assertMountedActionModalSee(["It's in the wrong place on the map", 'It moved to Main St.', '<b>New owners</b>', 'The hours are wrong', 'No note'])
        ->assertMountedActionModalDontSee('<b>New owners</b>', false)
        ->assertMountedActionModalDontSee('Old news');
});

it('lists the reported places for the owner with their reasons and actions', function (): void {
    $place = Place::factory()->create(['name' => 'Harbor Grill']);
    $quiet = Place::factory()->create(['name' => 'Quiet Cafe']);
    reportFrom('10.0.0.4', $place, ['reason' => 'wrong_hours']);
    foreach (['10.0.0.1', '10.0.0.2', '10.0.0.3'] as $ip) {
        reportFrom($ip, $place);
    }
    reportFrom('10.0.0.5', $place, ['reason' => 'wrong_hours'])->assertNotFound();

    $this->actingAs(User::factory()->owner()->create());
    expect(PlaceReportResource::getNavigationBadge())->toBe('1');
    $this->get('/admin/place-reports')->assertOk()->assertSee('Reports');
    Livewire::test(ListPlaceReports::class)
        ->assertCanSeeTableRecords([$place])->assertCanNotSeeTableRecords([$quiet])
        ->assertTableColumnFormattedStateSet('reasons', "It's closed for good: 3, The hours are wrong: 1", $place)
        ->assertTableColumnFormattedStateSet('hidden', 'Hidden by reports', $place)
        ->callTableAction('keep', $place);

    expect($place->fresh()->hidden_by_reports_at)->toBeNull()
        ->and(PlaceReportResource::getNavigationBadge())->toBeNull();

    app(ReportPlaceAction::class)->execute($place->fresh(), PlaceReportReason::Other, null, str_repeat('b', 64));
    Livewire::test(ListPlaceReports::class)->callTableAction('close', $place);
    expect($place->fresh()->is_visible)->toBeFalse();
});

it('keeps the report box closed for a notice that is not about a report', function (): void {
    $place = Place::factory()->create();

    $html = (string) $this->withSession(['status' => 'Check your inbox to confirm.'])->get("/places/{$place->slug}")->assertOk()->getContent();

    expect($html)->not->toMatch('/<details[^>]*\sopen[\s>]/')
        ->and(substr_count($html, 'Check your inbox to confirm.'))->toBeLessThanOrEqual(1);
});

it('opens the report box with the thanks after a report', function (): void {
    $place = Place::factory()->create();

    $this->from("/places/{$place->slug}")->post("/places/{$place->slug}/report", ['reason' => 'closed'])->assertRedirect();
    $html = (string) $this->get("/places/{$place->slug}")->getContent();

    expect($html)->toMatch('/<details[^>]*\sopen[\s>]/')->toContain('Thanks! We&#039;ll take a look.');
});
