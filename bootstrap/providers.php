<?php

use App\Providers\AppServiceProvider;
use App\Providers\EventServiceProvider;
use App\Providers\SocialiteAzureServiceProvider;
use SocialiteProviders\Manager\ServiceProvider;

return [
    AppServiceProvider::class,
    EventServiceProvider::class,
    SocialiteAzureServiceProvider::class,
    ServiceProvider::class,
];
