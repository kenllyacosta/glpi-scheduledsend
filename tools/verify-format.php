<?php

declare(strict_types=1);

// Compare each runtime file with the exact recorded historical blob.
chdir(dirname(__DIR__));
function canonicalTokens(string $code): array
{
    $result = [];
    foreach (token_get_all($code, TOKEN_PARSE) as $token) {
        if (!is_array($token)) {
            $result[] = $token;
            continue;
        }
        [$type, $value] = $token;
        if ($type === T_WHITESPACE) {
            continue;
        }
        if ($type === T_LINE || $type === T_HALT_COMPILER) {
            throw new RuntimeException('Line-sensitive PHP source requires manual review.');
        }
        // The opening tag token includes the first whitespace separator.
        if ($type === T_OPEN_TAG) {
            $value = rtrim($value);
        }
        $result[] = [$type, $value];
    }
    return $result;
}

try {
    $manifest = file('docs/QA-RUNTIME-BASELINE.sha256', FILE_IGNORE_NEW_LINES);
    if ($manifest === false || $manifest === []) {
        throw new RuntimeException('Missing original runtime manifest.');
    }
    $seen = [];
    $newManifest = [];
    foreach ($manifest as $line) {
        if (!preg_match('~^([a-f0-9]{64})  (\./(?:hook\.php|setup\.php|src/[a-zA-Z0-9_/]+\.php|templates/[a-zA-Z0-9_-]+\.html\.twig))$~D', $line, $matches)) {
            throw new RuntimeException('Unexpected manifest path.');
        }
        [, $originalHash, $file] = $matches;
        if (isset($seen[$file])) {
            throw new RuntimeException('Duplicate manifest path: ' . $file);
        }
        $seen[$file] = true;
        $original = shell_exec('git show ' . escapeshellarg('HEAD:' . substr($file, 2)));
        $current = file_get_contents($file);
        if ($original === null || $current === false || hash('sha256', $original) !== $originalHash) {
            throw new RuntimeException('Original runtime hash mismatch: ' . $file);
        }
        if (str_ends_with($file, '.php')) {
            if (canonicalTokens($original) !== canonicalTokens($current)) {
                throw new RuntimeException('Non-whitespace token difference: ' . $file);
            }
        } elseif ($original !== $current) {
            throw new RuntimeException('Non-PHP runtime file changed: ' . $file);
        }
        $newManifest[] = hash('sha256', $current) . '  ' . $file;
        printf("PASS %s %s\n", $file, $original === $current ? 'unchanged' : 'format-only PHP tokens');
    }
    $runtime = ['./hook.php', './setup.php'];
    foreach (['src', 'templates'] as $dir) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (!$file->isFile() || $file->isLink()) {
                throw new RuntimeException('Unexpected runtime entry.');
            }
            $runtime[] = './' . $file->getPathname();
        }
    }
    $expected = array_keys($seen);
    sort($runtime);
    sort($expected);
    if ($runtime !== $expected) {
        throw new RuntimeException('Runtime file set changed.');
    }
    if (file_put_contents('RUNTIME-SHA256SUMS', implode("\n", $newManifest) . "\n") === false) {
        throw new RuntimeException('Could not update runtime manifest.');
    }
    echo "PASS all runtime files checked; regenerated SHA-256 manifest.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Format verification failed: " . $e->getMessage() . PHP_EOL);
    exit(1);
}
