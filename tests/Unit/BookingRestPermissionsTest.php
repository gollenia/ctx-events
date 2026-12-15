<?php

declare(strict_types=1);

test('booking routes allow only administrators and the event author while booking creation stays public', function () {
    $process = proc_open(
        [PHP_BINARY, dirname(__DIR__) . '/Fixtures/booking-rest-permissions.php'],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );
    expect($process)->not->toBeFalse();
    $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    expect(proc_close($process))->toBe(0, $output);
});
