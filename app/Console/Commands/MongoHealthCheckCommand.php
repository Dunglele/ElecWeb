<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use MongoDB\Laravel\Connection as MongoLaravelConnection;
use Throwable;

class MongoHealthCheckCommand extends Command
{
    protected $signature = 'mongodb:check {--connection=mongodb : Database connection name to verify}';

    protected $description = 'Verify MongoDB Cloud (Atlas) connectivity, ping latency, and replica set transaction capability.';

    public function handle(): int
    {
        $connectionName = (string) $this->option('connection');
        $dsn = config("database.connections.{$connectionName}.dsn");
        $host = config("database.connections.{$connectionName}.host");
        $port = config("database.connections.{$connectionName}.port");

        if (empty($dsn)) {
            $this->warn("MONGODB_URI chưa được cấu hình trong .env — đang thử kết nối mặc định {$host}:{$port}.");
        }

        try {
            $start = microtime(true);
            $connection = DB::connection($connectionName);

            if (! $connection instanceof MongoLaravelConnection) {
                $this->error("Connection [{$connectionName}] is not using the mongodb driver.");

                return self::FAILURE;
            }

            $database = $connection->getDatabase();
            $ping = $database->command(['ping' => 1])->toArray();
            $elapsedMs = round((microtime(true) - $start) * 1000, 1);

            $hello = $database->command(['hello' => 1])->toArray();
            $helloDoc = isset($hello[0]) ? (array) $hello[0] : [];
            $replicaSet = $helloDoc['setName'] ?? null;
            $isWritablePrimary = (bool) ($helloDoc['isWritablePrimary'] ?? false);

            $collectionCount = count(iterator_to_array($database->listCollectionNames()));

            $this->info("MongoDB Cloud connection [{$connectionName}] OK ({$elapsedMs} ms)");
            $this->line('  Database: '.$database->getDatabaseName());
            $this->line('  Writable Primary: '.($isWritablePrimary ? 'yes' : 'no'));
            $this->line('  Replica Set (ACID Transactions): '.($replicaSet ? "yes ({$replicaSet})" : 'no (standalone)'));
            $this->line("  Collections: {$collectionCount}");
            $this->line('  Ping: '.((($ping[0]['ok'] ?? 0) == 1) ? 'ok' : 'unexpected'));

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error("MongoDB connection [{$connectionName}] failed: ".$e->getMessage());

            return self::FAILURE;
        }
    }
}
