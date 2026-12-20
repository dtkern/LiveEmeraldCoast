<?php

declare(strict_types=1);

use App\Filament\Admin\Resources\Posts\Pages\EditPost;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

it('reads and shows publish dates in the display timezone', function (): void {
    $this->actingAs(User::factory()->owner()->create());
    $post = Post::factory()->draft()->create(['slug' => 'dawn-patrol']);

    Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
        ->fillForm(['published_at' => '2026-12-22 08:00:00'])
        ->callAction('publish');

    expect($post->refresh()->published_at->equalTo(Carbon::parse('2026-12-22 08:00:00', 'America/Chicago')))->toBeTrue();

    $this->travelTo(Carbon::parse('2026-12-22 07:30:00', 'America/Chicago'));
    $this->get('/blog/dawn-patrol')->assertNotFound();

    $this->travelTo(Carbon::parse('2026-12-22 08:01:00', 'America/Chicago'));
    $this->get('/blog/dawn-patrol')->assertOk()->assertSee('December 22, 2026');
});

it('dates a late-evening post by the coast\'s calendar', function (): void {
    Post::factory()->published()->create(['slug' => 'late', 'published_at' => Carbon::parse('2026-12-10 20:00:00', 'America/Chicago')->utc()]);

    $this->get('/blog/late')->assertSee('December 10, 2026')->assertDontSee('December 11, 2026');
    $this->get('/blog')->assertSee('December 10, 2026');
});
