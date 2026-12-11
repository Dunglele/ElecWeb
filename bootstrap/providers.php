<?php

use App\Providers\AppServiceProvider;
use App\Providers\FirebaseAuthServiceProvider;
use App\Providers\MongoDbServiceProvider;

return [
    AppServiceProvider::class,
    FirebaseAuthServiceProvider::class,
    MongoDbServiceProvider::class,
];
