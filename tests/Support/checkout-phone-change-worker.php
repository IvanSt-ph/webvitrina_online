<?php

require dirname(__DIR__, 2).'/vendor/autoload.php';

use App\Database\SafeDatabaseTransactionsManager;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\TestDatabaseSafety;
use Tests\Support\TestWorkerBootstrap;

$input = json_decode(trim(fgets(STDIN)), true, flags: JSON_THROW_ON_ERROR);
TestWorkerBootstrap::boot($input['database']);
if (! app('db.transactions') instanceof SafeDatabaseTransactionsManager) {
    throw new RuntimeException('Production manager required.');
}
$connection = DB::connection();
$pdo = TestDatabaseSafety::assertConnected(app()->environment(), config('database'), $connection);
echo 'CONNECTION:'.$connection->selectOne('SELECT CONNECTION_ID() AS id')->id.PHP_EOL;
echo "BOOTED\n";
flush();

try {
    DB::transaction(function () use ($input): void {
        User::query()->whereKey($input['buyer'])->lockForUpdate()->firstOrFail();
        echo "LOCKED\n";
        flush();
        if (trim(fgets(STDIN)) !== 'release') {
            throw new RuntimeException('Expected release');
        }
        DB::table('users')->where('id', $input['buyer'])->update([
            'phone' => null, 'phone_verified_at' => null,
            'phone_verification_code' => null,
        ]);
    });
    echo "PHONE_CHANGED\n";
} finally {
    flush();
    TestDatabaseSafety::assertConnected(app()->environment(), config('database'), $connection, $pdo);
    while ($connection->transactionLevel() > 0) {
        $connection->rollBack();
    }
    $connection->disconnect();
    echo "CLOSED\n";
    flush();
}
