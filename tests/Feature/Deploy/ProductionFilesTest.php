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

it('hands the ACME email to Caddy', function (): void {
    expect(productionFile('compose.prod.yml'))->toMatch('/^    caddy:\n(?:        .*\n|\n)*?        environment:\n(?:            .*\n)*?            LEC_ACME_EMAIL: \$\{LEC_ACME_EMAIL[^}]*\}\n/m');
    expect(productionFile('docker/caddy/Caddyfile'))->toContain('{$LEC_ACME_EMAIL');
});

it('migrates with the new image before the containers switch to it', function (): void {
    $script = productionFile('docker/deploy/deploy.sh');
    $build = strpos($script, 'docker compose build');
    $migrate = strpos($script, 'docker compose run --rm --no-deps app php artisan migrate --force');
    $up = strpos($script, 'docker compose up -d --remove-orphans');

    expect($build)->toBeInt()->and($migrate)->toBeInt()->and($up)->toBeInt()
        ->and($build < $migrate && $migrate < $up)->toBeTrue()
        ->and($script)->not->toContain('exec -T app php artisan migrate');
});

it('lets the worker finish its longest job before Docker stops it', function (): void {
    $compose = productionFile('compose.prod.yml');
    preg_match('/^    worker:\n(?:        .*\n|\n)*?        command: [^\n]*--timeout=(\d+)/m', $compose, $timeout);
    preg_match('/^    worker:\n(?:        .*\n|\n)*?        stop_grace_period: (\d+)s\n/m', $compose, $grace);

    expect($timeout[1] ?? null)->not->toBeNull()->and($grace[1] ?? null)->not->toBeNull()
        ->and((int) ($grace[1] ?? 0))->toBeGreaterThan((int) ($timeout[1] ?? 0));
});

it('caches the built assets for a year and the media for 30 days', function (): void {
    $nginx = productionFile('docker/nginx/default.conf');

    expect($nginx)->toMatch('#location \^~ /build/assets/ \{[^}]*add_header Cache-Control "public, max-age=31536000, immutable";#s')
        ->and($nginx)->toMatch('#location \^~ /storage/ \{[^}]*expires 30d;#s');
});

it('never caches a missing build file', function (): void {
    preg_match('#location \^~ /build/assets/ \{[^}]*\}#s', productionFile('docker/nginx/default.conf'), $block);

    expect($block[0] ?? '')->not->toMatch('#Cache-Control[^;]*always;#');
});

it('compresses text in nginx', function (): void {
    $nginx = productionFile('docker/nginx/default.conf');

    expect($nginx)->toContain('gzip on;')
        ->and($nginx)->toMatch('#gzip_types[^;]*text/css#')
        ->and($nginx)->toMatch('#gzip_types[^;]*application/javascript#');
});

it('repeats the security headers in every location that adds a header', function (): void {
    preg_match_all('#location [^{]+\{(?:[^{}]|\{[^{}]*\})*\}#s', productionFile('docker/nginx/default.conf'), $blocks);
    $adding = array_filter($blocks[0], fn (string $block): bool => str_contains($block, 'add_header'));

    expect($adding)->not->toBeEmpty();

    foreach ($adding as $block) {
        expect($block)->toContain('X-Content-Type-Options')
            ->and($block)->toContain('X-Frame-Options')
            ->and($block)->toContain('Referrer-Policy');
    }
});
