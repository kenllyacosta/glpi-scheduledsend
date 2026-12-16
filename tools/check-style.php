<?php

declare(strict_types=1);

// Enforce every PSR-12 error. Only the standard's soft line-length warning
// is advisory, and each warning is printed; all other warnings block release.
chdir(dirname(__DIR__));
$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg('vendor/bin/phpcs')
    . ' --standard=PSR12 --extensions=php --report=json --no-colors -q src setup.php hook.php';
$lines = [];
$status = 0;
exec($command, $lines, $status);
try {
    $report = json_decode(implode("\n", $lines), true, 512, JSON_THROW_ON_ERROR);
    if (
        !in_array($status, [0, 1, 2, 3], true)
        || !is_array($report['files'] ?? null)
        || !is_int($report['totals']['errors'] ?? null)
        || !is_int($report['totals']['warnings'] ?? null)
    ) {
        throw new RuntimeException('Invalid PHPCS result.');
    }
    $errors = 0;
    $warnings = 0;
    $blockingWarnings = 0;
    foreach ($report['files'] as $file => $result) {
        if (!is_array($result['messages'] ?? null)) {
            throw new RuntimeException('Invalid PHPCS file result.');
        }
        foreach ($result['messages'] as $message) {
            $type = $message['type'] ?? '';
            $source = $message['source'] ?? '';
            if ($type === 'ERROR') {
                ++$errors;
            } elseif ($type === 'WARNING') {
                ++$warnings;
                if ($source !== 'Generic.Files.LineLength.TooLong') {
                    ++$blockingWarnings;
                }
            } else {
                throw new RuntimeException('Unknown PHPCS message type.');
            }
            printf(
                "%s:%d:%d [%s] %s (%s)\n",
                $file,
                $message['line'],
                $message['column'],
                $type,
                $message['message'],
                $source
            );
        }
    }
    if (
        $errors !== $report['totals']['errors']
        || $warnings !== $report['totals']['warnings']
        || ($status !== 0 && $errors + $warnings === 0)
    ) {
        throw new RuntimeException('Inconsistent PHPCS result.');
    }
    printf("PHPCS: %d errors, %d warnings (%d blocking).\n", $errors, $warnings, $blockingWarnings);
    exit($errors === 0 && $blockingWarnings === 0 ? 0 : 1);
} catch (Throwable $e) {
    fwrite(STDERR, 'PHPCS gate failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
