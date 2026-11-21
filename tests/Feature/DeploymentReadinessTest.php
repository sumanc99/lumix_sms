<?php

use App\Providers\AppServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

it('treats a request that reached a load balancer over https as secure', function () {
    Route::get('/_probe/scheme', fn (Request $request) => response()->json([
        'secure' => $request->isSecure(),
        'url' => url('/somewhere'),
    ]));

    $this->get('/_probe/scheme', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'lumix.example', 'X-Forwarded-Port' => '443'])
        ->assertOk()
        ->assertJson(['secure' => true, 'url' => 'https://lumix.example/somewhere']);
});

it('answers the health check used by hosting platforms', function () {
    $this->get('/up')->assertOk();
});

it('reads the application timezone from the environment, defaulting to UTC', function () {
    expect(config('app.timezone'))->toBe(env('APP_TIMEZONE', 'UTC'))
        ->and(app()->make('config')->get('filesystems.disks.public.driver'))->toBe(env('PUBLIC_DISK_DRIVER', 'local') === 's3' ? 's3' : 'local');
});

it('boots without a database, as on a build server that has none yet', function () {
    $original = DB::getDefaultConnection();
    config(['database.connections.missing' => ['driver' => 'sqlite', 'database' => '/nonexistent/lumix.sqlite', 'foreign_key_constraints' => true]]);
    DB::setDefaultConnection('missing');

    try {
        (new AppServiceProvider(app()))->boot();
    } finally {
        DB::setDefaultConnection($original);
        DB::purge('missing');
    }

    expect(DB::getDefaultConnection())->toBe($original); // reaching here means no exception escaped
});

it('keeps every index and key name the migrations create within MySQL\'s 64 characters', function () {
    $blueprints = [];
    app()->afterResolving(Blueprint::class, function (Blueprint $blueprint) use (&$blueprints): void {
        $blueprints[] = $blueprint;
    });

    // pretend: the migrations' statements are only built, never run
    foreach (glob(database_path('migrations/*.php')) as $file) {
        $migration = require $file;
        DB::connection()->pretend(fn () => $migration->up());
    }

    $tooLong = collect($blueprints)
        ->flatMap(fn (Blueprint $blueprint): array => $blueprint->getCommands())
        ->filter(fn ($command): bool => in_array($command->name, ['index', 'unique', 'primary', 'foreign', 'fullText', 'spatialIndex'], true))
        ->map(fn ($command): string => (string) $command->index)
        ->filter(fn (string $name): bool => strlen($name) > 64)
        ->values()
        ->all();

    expect($blueprints)->not->toBeEmpty()
        ->and($tooLong)->toBe([]);
});
