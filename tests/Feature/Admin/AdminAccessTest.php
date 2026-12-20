<?php

declare(strict_types=1);

use App\Models\User;

it('lets the owner into the dashboard', function (): void {
    $this->actingAs(User::factory()->owner()->create())->get('/admin')->assertOk();
});

it('keeps everyone else out', function (): void {
    $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
    auth()->logout();
    $this->get('/admin')->assertRedirect('/admin/login');
});
