<?php

use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\PlatformServiceProvider;
use App\Providers\RateLimitServiceProvider;

return [
    PlatformServiceProvider::class,
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    RateLimitServiceProvider::class,
];
