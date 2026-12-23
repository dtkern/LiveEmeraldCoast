<?php

declare(strict_types=1);

use App\Enums\SubscriberStatus;
use App\Models\Area;
use App\Models\Subscriber;
use Database\Seeders\AreaSeeder;
use Illuminate\Support\Facades\Notification;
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

it('ignores a forwarded port and prefix that a client slipped through the proxy', function (): void {
    $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.7'])
        ->withHeaders([
            'X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'localhost', 'X-Forwarded-For' => '198.51.100.4',
            'X-Forwarded-Port' => '8443', 'X-Forwarded-Prefix' => '/evil',
        ])
        ->get('/newsletter')
        ->assertOk()
        ->assertSee('action="https://localhost/newsletter"', false)
        ->assertDontSee(':8443', false)
        ->assertDontSee('/evil', false);
});

it('accepts an https signed link proxied over the IPv6 side of the Docker network', function (): void {
    $subscriber = Subscriber::factory()->pending()->create();

    $this->withServerVariables(['REMOTE_ADDR' => 'fd4c:6563::3'])
        ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'localhost', 'X-Forwarded-For' => '2001:db8::7'])
        ->get(httpsSignedConfirm($subscriber))
        ->assertOk();
});

it('counts the signup limit per visitor behind the proxy, not per proxy', function (): void {
    Notification::fake();
    $area = Area::first();
    $from = fn (string $client) => $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.7'])
        ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'localhost', 'X-Forwarded-For' => $client]);

    foreach (range(1, 5) as $i) {
        $from('198.51.100.4')->post('/newsletter', ['email' => "a{$i}@example.test", 'home_area_id' => $area->id])->assertRedirect();
    }

    $from('198.51.100.4')->post('/newsletter', ['email' => 'a6@example.test', 'home_area_id' => $area->id])->assertStatus(429);
    $from('2001:db8::7')->post('/newsletter', ['email' => 'b1@example.test', 'home_area_id' => $area->id])->assertRedirect();
});
