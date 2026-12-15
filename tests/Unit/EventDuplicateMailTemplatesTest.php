<?php

declare(strict_types=1);

test('duplicates event mail templates intact and independently for every date', function () {
    $process = proc_open(
        [PHP_BINARY, dirname(__DIR__) . '/Fixtures/duplicate-event-mail.php'],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );
    expect($process)->not->toBeFalse();
    $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    expect(proc_close($process))->toBe(0, $output);
});
