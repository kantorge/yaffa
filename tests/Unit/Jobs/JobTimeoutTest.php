<?php

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\Attributes\Timeout;

/** @return array<string, int> */
function queuedClassTimeouts(): array
{
    $timeouts = [];

    foreach (['Jobs', 'Listeners', 'Mail', 'Notifications'] as $directory) {
        foreach (glob(app_path("{$directory}/*.php")) ?: [] as $file) {
            $class = "App\\{$directory}\\" . basename($file, '.php');

            if (! is_subclass_of($class, ShouldQueue::class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);
            $attribute = $reflection->getAttributes(Timeout::class)[0] ?? null;
            $timeouts[$class] = $attribute?->newInstance()->timeout
                ?? $reflection->getDefaultProperties()['timeout']
                ?? 60; // the default --timeout of queue:work
        }
    }

    return $timeouts;
}

it('gives every queued class time to finish before the queue hands it to another worker', function (string $connection) {
    $timeouts = queuedClassTimeouts();

    expect(max($timeouts))->toBeGreaterThan(60)
        ->and(max($timeouts))->toBeLessThan(config("queue.connections.{$connection}.retry_after"));
})->with(['redis', 'database']);

it('lets a running job finish when the Docker worker is stopped', function () {
    $config = file_get_contents(base_path('docker/supervisord.conf'));
    preg_match('/^stopwaitsecs=(\d+)$/m', $config, $wait);
    preg_match('/queue:work .*--timeout=(\d+)/', $config, $timeout);
    $longest = max((int) ($timeout[1] ?? 60), ...array_values(queuedClassTimeouts()));

    expect((int) ($wait[1] ?? 0))->toBeGreaterThan($longest)
        ->and(config('queue.connections.redis.retry_after'))->toBeGreaterThan($longest);
});
