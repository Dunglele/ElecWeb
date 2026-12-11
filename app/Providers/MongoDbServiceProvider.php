<?php

declare(strict_types=1);

namespace App\Providers;

use App\Database\MongoConnection;
use App\Database\MongoDatabasePresenceVerifier;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Factory as ValidationFactory;

class MongoDbServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Override the mongodb database driver with our nested-transaction-aware MongoConnection.
        $this->app->resolving('db', function ($db): void {
            $this->registerMongoDriver($db);
        });

        // Override Laravel's deferred ValidationServiceProvider presence verifier so integer `id` / `*_id` rules work on MongoDB.
        $this->app->extend('validation.presence', function ($service, $app): MongoDatabasePresenceVerifier {
            return new MongoDatabasePresenceVerifier($app['db']);
        });
    }

    public function boot(): void
    {
        if ($this->app->resolved('db')) {
            $this->registerMongoDriver($this->app->make('db'));
        }

        $this->app->afterResolving('validator', function (ValidationFactory $validator): void {
            $validator->setPresenceVerifier($this->app->make('validation.presence'));
        });
    }

    private function registerMongoDriver(mixed $db): void
    {
        $db->extend('mongodb', function (array $config, string $name): MongoConnection {
            $config['name'] = $name;

            return new MongoConnection($config);
        });
    }
}
