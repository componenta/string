<?php

declare(strict_types=1);

/** @return array<array-key, mixed> */
function runStringFixture(string ...$arguments): array
{
    $process = proc_open([PHP_BINARY, ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    expect(is_resource($process))->toBeTrue();

    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    expect(proc_close($process))->toBe(0, $errors . $output)
        ->and($errors)->toBe('');

    return json_decode($output, true, flags: JSON_THROW_ON_ERROR);
}

it('reports native text failures through the public functions and restores the caller error handler', function (): void {
    if (!function_exists('proc_open')) {
        $this->markTestSkipped('Isolated PHP processes are unavailable.');
    }

    expect(runStringFixture(
        '-d', 'disable_functions=grapheme_strlen,grapheme_substr,grapheme_str_split,iconv',
        __DIR__ . '/fixtures/native-text-failures.php',
    ))->toBe([
        'byte prefix' => 'é',
        'length' => RuntimeException::class,
        'slice' => RuntimeException::class,
        'chunks' => RuntimeException::class,
        'conversion refused' => InvalidArgumentException::class,
        'diagnostic with output' => InvalidArgumentException::class,
        'invalid decoded text' => InvalidArgumentException::class,
        'invalid target bytes' => RuntimeException::class,
    ]);
});

it('wraps ICU failures and preserves the cause only when ICU threw an exception', function (): void {
    if (!function_exists('proc_open')) {
        $this->markTestSkipped('Isolated PHP processes are unavailable.');
    }

    $builtIn = runStringFixture('-n', '-r', 'echo json_encode(get_loaded_extensions());');
    if (in_array('intl', $builtIn, true)) {
        $this->markTestSkipped('This PHP build cannot isolate the built-in intl extension.');
    }

    $options = ['-n'];
    if (!in_array('mbstring', $builtIn, true)) {
        array_push($options, '-d', 'extension_dir=' . ini_get('extension_dir'), '-d', 'extension=mbstring');
    }
    $options[] = __DIR__ . '/fixtures/intl-failures.php';

    expect(runStringFixture(...$options))->toBe([
        'byte prefix' => 'é',
        'normalization' => [null, IntlException::class],
        'word boundaries' => [null, IntlException::class],
        'grapheme boundaries' => [null, IntlException::class],
    ]);
});
