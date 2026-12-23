<?php

declare(strict_types=1);

use App\Filament\Admin\Resources\Subscribers\Pages\ListSubscribers;
use App\Models\Area;
use App\Models\Subscriber;
use App\Models\User;
use Database\Seeders\AreaSeeder;
use Livewire\Livewire;

it('lists the subscribers with their status and counts the confirmed ones', function (): void {
    $this->seed(AreaSeeder::class);
    $this->actingAs(User::factory()->owner()->create());
    $destin = Area::where('slug', 'destin')->firstOrFail();
    $navarre = Area::where('slug', 'navarre')->firstOrFail();
    $pending = Subscriber::factory()->pending()->create(['email' => 'p@example.test', 'home_area_id' => $destin->id]);
    $confirmed = Subscriber::factory()->confirmed()->create(['email' => 'c@example.test']);
    $confirmed->extraAreas()->attach($navarre->id);
    Subscriber::factory()->confirmed()->create();
    Subscriber::factory()->unsubscribed()->create();

    $this->get('/admin/subscribers')->assertOk()
        ->assertSee('Subscribers')->assertSee('2 confirmed subscribers')
        ->assertSee('Waiting for confirmation')->assertSee('Subscribed')->assertSee('Unsubscribed')
        ->assertSee('p@example.test')->assertSee($destin->name)->assertSee($navarre->name);

    Livewire::test(ListSubscribers::class)
        ->filterTable('status', 'pending')
        ->assertCanSeeTableRecords([$pending])->assertCanNotSeeTableRecords([$confirmed]);
    Livewire::test(ListSubscribers::class)
        ->filterTable('home_area_id', $destin->id)
        ->assertCanSeeTableRecords([$pending]);
});

it('keeps members out of the subscribers', function (): void {
    $this->actingAs(User::factory()->create())->get('/admin/subscribers')->assertForbidden();
});
