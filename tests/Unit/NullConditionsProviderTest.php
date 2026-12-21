<?php

declare(strict_types=1);

use App\Models\Beach;
use App\Models\Town;
use App\Services\Conditions\NullConditionsProvider;

it('has no conditions for any town or beach', function (): void {
    $provider = new NullConditionsProvider;

    expect($provider->forTown(new Town))->toBeNull()->and($provider->forBeach(new Beach))->toBeNull();
});
