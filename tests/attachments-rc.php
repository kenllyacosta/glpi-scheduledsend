<?php
/** SPDX-License-Identifier: GPL-3.0-or-later */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require_once __DIR__ . '/../src/Attachments.php';
require_once __DIR__ . '/../src/ClamavScanner.php';

use GlpiPlugin\Scheduledsend\Attachments;
use GlpiPlugin\Scheduledsend\ClamavScanner;

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    ++$checks;
};
$reject = static function (callable $test, string $label) use ($check): void {
    try {
        $test();
    } catch (InvalidArgumentException | RuntimeException | JsonException $e) {
        $check(true, $label);
        return;
    }
    throw new RuntimeException('FAIL: ' . $label);
};
$check(Attachments::capture([], 0, false) === null, 'empty request');
$check(Attachments::capture(['name' => [''], 'tmp_name' => [''], 'error' => [UPLOAD_ERR_NO_FILE], 'size' => [0]], 0, false) === null, 'no file selected');
$reject(static fn() => Attachments::capture(['name' => 'file.txt'], 0, false), 'malformed upload rejected');
$reject(static fn() => Attachments::capture(['name' => ['file.txt'], 'tmp_name' => ['/tmp/test'], 'error' => [UPLOAD_ERR_OK], 'size' => [10]], 0, true), 'private upload rejected before reading');
$payload = "ordinary text file\n";
$file = Attachments::record('sample file.txt', $payload);
$check($file['size'] === strlen($payload) && base64_decode($file['data'], true) === $payload, 'payload roundtrip');
$check(hash_equals(hash('sha256', $payload), $file['sha256']), 'integrity');
$stored = json_encode([$file], JSON_THROW_ON_ERROR);
$check(Attachments::metadata($stored) === [['name'=>'sample file.txt', 'size'=>strlen($payload)]], 'metadata only');
$check(Attachments::metadata(null) === [], 'null attachments backward compatibility');
$check(Attachments::prepare(['attachments' => null]) === [], 'legacy worker');
foreach (['../x.txt', '.x.txt', 'x.php', 'x.svg', 'x.zip', 'a..txt', 'x.txt/../x.txt', "x\0.txt", str_repeat('A', 101) . '.txt'] as $bad) {
    $reject(static fn() => Attachments::record($bad, $payload), 'unsafe filename');
}
$reject(static fn() => Attachments::record('not-an-image.png', $payload), 'spoofed MIME');
$reject(static fn() => Attachments::record('empty.txt', ''), 'empty file');
$reject(static fn() => Attachments::record('too-big.txt', str_repeat('A', Attachments::MAX_FILE_BYTES + 1)), 'size limit');
$badRecord = $file;
$badRecord['sha256'] = str_repeat('0', 64);
$reject(static fn() => Attachments::metadata(json_encode([$badRecord], JSON_THROW_ON_ERROR)), 'integrity mismatch');
$badRecord = $file;
$badRecord['data'] = '****';
$reject(static fn() => Attachments::metadata(json_encode([$badRecord], JSON_THROW_ON_ERROR)), 'invalid base64');
$reject(static fn() => Attachments::metadata(json_encode([$file, $file, $file], JSON_THROW_ON_ERROR)), 'payload count');
$reject(static fn() => Attachments::metadata('{"name":"bad"}'), 'non-list payload');
$reject(static fn() => Attachments::metadata('!'), 'invalid JSON');
$check(ClamavScanner::acceptedResponse("stream: OK\0"), 'only exact scanner OK accepted');
foreach (['', "stream: Eicar-Signature FOUND\0", "stream: ERROR\0", "stream: OK\n", "stream: OK\0junk"] as $badResponse) {
    $check(!ClamavScanner::acceptedResponse($badResponse), 'fail closed scanner response');
}
echo "PASS $checks attachment checks (pure validation, no live scanner/GLPI publication)\n";
