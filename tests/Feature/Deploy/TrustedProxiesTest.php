<?php

declare(strict_types=1);

use App\Enums\SubscriberStatus;
use App\Models\Subscriber;
use Database\Seeders\AreaSeeder;
use Illuminate\Support\Facades\URL;

/**
 * In production Caddy ends TLS and proxies plain http to nginx from inside
 * the Docker network, telling the scheme in X-Forwarded-Proto. A signed link
 * made for https must still validate there, and only a proxy on the private
 * network may say the visit was https.
 */
function httpsSignedConfirm(Subscriber $subscriber): string
{
    URL::forceScheme('https');
    $url = URL::temporarySignedRoute('newsletter.confirm', now()->addDays(7), ['subscriber' => $subscriber->id]);
    URL::forceScheme(null);

    return str_replace('https://', 'http://', $url);
}

beforeEach(function (): void {
    $this->seed(AreaSeeder::class);
});

it('accepts an https signed link proxied from the Docker network', function (): void {
    $subscriber = Subscriber::factory()->pending()->create();

    $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.7'])
        ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'localhost', 'X-Forwarded-For' => '198.51.100.4'])
        ->get(httpsSignedConfirm($subscriber))
        ->assertOk()
        ->assertSee('action="https://localhost/newsletter/confirm/'.$subscriber->id, false);

    expect($subscriber->fresh()->status)->toBe(SubscriberStatus::Pending);
});

it('ignores a forwarded scheme from outside the private network', function (): void {
    $subscriber = Subscriber::factory()->pending()->create();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'localhost'])
        ->get(httpsSignedConfirm($subscriber))
        ->assertForbidden();
});
