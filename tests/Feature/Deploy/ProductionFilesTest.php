<?php

declare(strict_types=1);

/**
 * The production files, read as text: the stack is closed by default and
 * deploys only by hand. Their syntax is checked outside the suite
 * (`bash -n`, `docker compose config --quiet`).
 */
function productionFile(string $path): string
{
    $text = file_get_contents(base_path($path));

    if ($text === false) {
        throw new RuntimeException("No {$path}.");
    }

    return $text;
}

it('publishes only Caddy on the production stack', function (): void {
    $compose = productionFile('compose.prod.yml');
    expect(preg_match_all('/^\s+ports:/m', $compose))->toBe(1)
        ->and($compose)->toMatch('/caddy:.*?ports:\s*\n\s*- "80:80"\s*\n\s*- "443:443"/s')
        ->and($compose)->not->toContain('./:/var/www');
});

it('runs every long-lived service with a restart policy and no source bind mount', function (): void {
    $compose = productionFile('compose.prod.yml');

    expect($compose)->toMatch('/^x-php-service: &php-service\n(?:    .*\n)*?    restart: unless-stopped/m');

    foreach (['app', 'worker', 'scheduler'] as $service) {
        expect($compose)->toMatch("/^    {$service}:\n        <<: \\*php-service/m");
    }

    foreach (['webserver', 'caddy', 'mysql'] as $service) {
        expect($compose)->toMatch("/^    {$service}:\n(?:        .*\n|\n)*?        restart: unless-stopped/m");
    }

    expect($compose)->not->toMatch('#^\s+- \.{1,2}/?:#m')
        ->and($compose)->toContain('"443:443/udp"');
});

it('ships a production env template that is closed by default', function (): void {
    $env = productionFile('.env.production.example');
    expect($env)->toContain("APP_ENV=production\n")->toContain("APP_DEBUG=false\n")->toMatch('/^APP_KEY=$/m')
        ->toContain("SESSION_SECURE_COOKIE=true\n")->toContain("MAIL_MAILER=smtp\n")->toMatch('/^MAIL_PASSWORD=$/m')
        ->toMatch('/^DB_PASSWORD=$/m');
});

it('lists every LEC_ key of the development template in the production one', function (): void {
    preg_match_all('/^(LEC_[A-Z0-9_]+)=/m', productionFile('.env.example'), $development);
    preg_match_all('/^(LEC_[A-Z0-9_]+)=/m', productionFile('.env.production.example'), $production);

    expect(array_diff(array_diff($development[1], ['LEC_STACK']), $production[1]))->toBe([]);
});

it('deploys only by hand from main', function (): void {
    $workflow = productionFile('.github/workflows/deploy.yml');
    expect($workflow)->toMatch('/^on:\s*\n\s+workflow_dispatch:\s*$/m')->not->toMatch('/^\s+(push|pull_request|schedule):/m')
        ->toContain("github.ref != 'refs/heads/main'")->toContain('permissions: {}')
        ->toContain('concurrency: deploy-production')
        ->toContain('DEPLOY_HOST')->toContain('DEPLOY_SSH_KEY')->toContain('DEPLOY_KNOWN_HOSTS');
});

it('redirects www and sends the security headers', function (): void {
    $caddy = productionFile('docker/caddy/Caddyfile');
    expect($caddy)->toContain('Strict-Transport-Security')->toContain('X-Content-Type-Options')->toMatch('/www\.\{\$LEC_DOMAIN[^}]*\}.*redir/s')
        ->toContain('Referrer-Policy')->toContain('X-Frame-Options')->toContain('encode zstd gzip')
        ->toContain('reverse_proxy webserver:80');
});

it('never prints the env or the compose config while deploying', function (): void {
    foreach (glob(base_path('docker/deploy/*.sh')) ?: [] as $script) {
        expect((string) file_get_contents($script))
            ->not->toMatch('/\bcat\s+[^|\n]*\.env\b/')
            ->not->toMatch('/compose(?:\s+(?:-f|--env-file)\s+\S+)*\s+config\b(?!:)(?![^\n]*(?:--quiet|\|))/');
    }

    expect(productionFile('docker/deploy/entry.sh'))->toContain('deploy)');
});

it('gives the Docker network an IPv6 side so IPv6 visitors keep their own address', function (): void {
    expect(productionFile('compose.prod.yml'))->toMatch('/^networks:\n    lec_network:\n(?:        .*\n)*?        enable_ipv6: true\n/m')
        ->toMatch('/subnet: "?fd[0-9a-f]{2}:[0-9a-f:]+\/64"?/');
    expect(productionFile('docs/runbook.md'))->toContain('ip6tables')->toContain('docker compose logs --tail=5 webserver');
});
