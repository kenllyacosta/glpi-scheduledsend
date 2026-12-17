<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Scheduledsend;

use CommonDBTM;
use CommonITILObject;
use Document;
use RuntimeException;
use Session;

/**
 * Candidate feature: public deferred attachments. Pending bytes live exclusively in
 * the plugin DB row; no document object, URL, or temporary GLPI upload is exposed.
 */
final class Attachments
{
    public const MAX_FILES = 2;
    public const MAX_FILE_BYTES = 1048576;
    private const MAX_PAYLOAD_BYTES = 2900000;
    private const ALLOWED = [
        'txt' => ['text/plain'],
        'pdf' => ['application/pdf'],
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
    ];

    public static function available(int $entityId): bool
    {
        return (bool)(EntitySettings::forEntity($entityId)['attachments_enabled'] ?? false)
            && Session::haveRight(Document::$rightname, CREATE)
            && ClamavScanner::available()
            && class_exists(\finfo::class);
    }

    /** Capture only uploads genuinely associated with this request, never submitted paths or temp IDs. */
    public static function capture(array $files, int $entityId, bool $private): ?string
    {
        if ($files === []) {
            return null;
        }
        foreach (['name', 'tmp_name', 'size', 'error'] as $key) {
            if (!isset($files[$key]) || !is_array($files[$key]) || !array_is_list($files[$key])) {
                throw new \InvalidArgumentException('Invalid attachment upload.');
            }
        }
        $count = count($files['name']);
        if (
            $count > self::MAX_FILES || count($files['tmp_name']) !== $count
            || count($files['error']) !== $count || count($files['size']) !== $count
        ) {
            throw new \InvalidArgumentException('Invalid number of attachments.');
        }
        $records = [];
        foreach ($files['name'] as $i => $name) {
            if (
                $files['error'][$i] === UPLOAD_ERR_NO_FILE && $name === ''
                && $files['tmp_name'][$i] === '' && $files['size'][$i] === 0
            ) {
                continue;
            }
            if ($private || !self::available($entityId)) {
                throw new \InvalidArgumentException('Attachments are disabled or require a public send and an available scanner.');
            }
            $tmp = $files['tmp_name'][$i];
            $size = $files['size'][$i];
            if (
                $files['error'][$i] !== UPLOAD_ERR_OK || !is_string($name) || !is_string($tmp)
                || !is_int($size) || $size < 1 || $size > self::MAX_FILE_BYTES
                || !is_uploaded_file($tmp) || filesize($tmp) !== $size
            ) {
                throw new \InvalidArgumentException('Invalid attachment upload.');
            }
            self::validatePolicy($name);
            $bytes = file_get_contents($tmp, false, null, 0, self::MAX_FILE_BYTES + 1);
            if (!is_string($bytes) || strlen($bytes) !== $size) {
                throw new \InvalidArgumentException('Attachment read failed.');
            }
            $record = self::record($name, $bytes);
            ClamavScanner::assertClean($bytes);
            $records[] = $record;
        }
        return $records === [] ? null : json_encode($records, JSON_THROW_ON_ERROR);
    }

    /** A strict, testable payload builder. Never trust MIME from the browser. */
    public static function record(string $name, string $bytes): array
    {
        self::validateName($name);
        $size = strlen($bytes);
        if ($size < 1 || $size > self::MAX_FILE_BYTES) {
            throw new \InvalidArgumentException('Attachment exceeds its size limit.');
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (!is_string($mime) || !in_array($mime, self::ALLOWED[$ext], true)) {
            throw new \InvalidArgumentException('Invalid attachment content type.');
        }
        return ['name' => $name, 'size' => $size, 'sha256' => hash('sha256', $bytes),
            'data' => base64_encode($bytes)];
    }

    /** Metadata only; callers must authorize row ownership before invoking. */
    public static function metadata(?string $stored): array
    {
        return array_map(
            static fn(array $file): array => ['name' => $file['name'], 'size' => $file['size']],
            self::decode($stored)
        );
    }

    /** Recheck entity switch, privacy, file types, integrity and antivirus before any native add. */
    public static function prepare(array $row): array
    {
        $files = self::decode($row['attachments'] ?? null);
        if ($files === []) {
            return [];
        }
        if (
            (bool)$row['is_private'] || !self::available((int)$row['entities_id'])
            || !in_array($row['kind'] ?? 'followup', ['followup', 'task', 'solution'], true)
        ) {
            throw new RuntimeException('Attachment policy no longer permits publication.');
        }
        foreach ($files as $file) {
            self::validatePolicy($file['name']);
            ClamavScanner::assertClean(base64_decode($file['data'], true));
        }
        return $files;
    }

    /**
     * Add public documents via GLPI API after the native item is created and before
     * the worker commits. If anything fails, the worker must roll back and mark
     * uncertainty, never retry. Followup email may be built before attachment linking.
     */
    public static function publish(CommonITILObject $ticket, array $row, CommonDBTM $nativeObject, array $prepared): void
    {
        if ($prepared === []) {
            if (self::decode($row['attachments'] ?? null) !== []) {
                throw new RuntimeException('Missing prepared attachments.');
            }
            return;
        }
        if (
            $prepared !== self::decode($row['attachments'] ?? null) || (bool)$row['is_private']
            || !self::available((int)$row['entities_id'])
            || (int)$ticket->fields['entities_id'] !== (int)$row['entities_id']
        ) {
            throw new RuntimeException('Attachment policy no longer permits publication.');
        }
        $kind = $row['kind'] ?? 'followup';
        $ref = ItemRef::fromItem($ticket);
        if (
            !in_array($kind, ['followup', 'task', 'solution'], true)
            || ItemRef::fromRow($row)->storage() !== $ref->storage()
        ) {
            throw new RuntimeException('Unsupported attachment target.');
        }
        $expectedClass = $ref->nativeClass($kind);
        $nativeId = $nativeObject->getID();
        if (
            get_class($nativeObject) !== $expectedClass || $nativeId <= 0
            || !$nativeObject->getFromDB($nativeId)
            || (int)$nativeObject->fields['users_id'] !== (int)$row['users_id']
            || (bool)($nativeObject->fields['is_private'] ?? false)
            || !self::hasNativeParent($nativeObject, $ref, $kind)
            || !$nativeObject->canAddItem(Document::class)
        ) {
            throw new RuntimeException('Native attachment target not authorized.');
        }
        foreach ($prepared as $file) {
            self::createDocument($ticket, $nativeObject, $file);
        }
    }

    private static function hasNativeParent(CommonDBTM $native, ItemRef $ref, string $kind): bool
    {
        foreach ($ref->nativeWhere($kind) as $field => $value) {
            if (!array_key_exists($field, $native->fields)) {
                return false;
            }
            if (is_int($value) ? (int)$native->fields[$field] !== $value : $native->fields[$field] !== $value) {
                return false;
            }
        }
        return true;
    }

    private static function validateName(string $name): void
    {
        if (
            strlen($name) > 100 || !preg_match('/^[A-Za-z0-9][A-Za-z0-9 _-]*\.[A-Za-z0-9]+$/D', $name)
            || str_contains($name, '..') || !array_key_exists(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::ALLOWED)
        ) {
            throw new \InvalidArgumentException('Invalid attachment filename.');
        }
    }

    /** Check the live GLPI upload policy, not merely this plugin's allowlist. */
    private static function validatePolicy(string $name): void
    {
        self::validateName($name);
        if (
            !Document::isValidDoc($name)
            || (defined('GLPI_DISALLOWED_UPLOADS_PATTERN') && GLPI_DISALLOWED_UPLOADS_PATTERN
                && preg_match(GLPI_DISALLOWED_UPLOADS_PATTERN, $name) !== 0)
        ) {
            throw new \InvalidArgumentException('Attachment type is not allowed by GLPI.');
        }
        global $CFG_GLPI;
        // GLPI 12.0.3 Document::getMaxUploadSize declares the configured value in MiB.
        // The RC's stricter 1 MiB/file cap is below every positive whole-MiB limit.
        if (!isset($CFG_GLPI['document_max_size']) || (int)$CFG_GLPI['document_max_size'] < 1) {
            throw new \InvalidArgumentException('GLPI upload size policy is not available.');
        }
    }

    /** Verify every persisted record and cap work before decoding. */
    private static function decode(?string $stored): array
    {
        if ($stored === null || $stored === '') {
            return [];
        }
        if (strlen($stored) > self::MAX_PAYLOAD_BYTES) {
            throw new RuntimeException('Invalid stored attachments.');
        }
        $files = json_decode($stored, true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($files) || !array_is_list($files) || count($files) < 1 || count($files) > self::MAX_FILES) {
            throw new RuntimeException('Invalid stored attachments.');
        }
        foreach ($files as $file) {
            if (
                !is_array($file) || count($file) !== 4 || !is_string($file['name'] ?? null)
                || !is_int($file['size'] ?? null) || !is_string($file['data'] ?? null)
                || !is_string($file['sha256'] ?? null)
            ) {
                throw new RuntimeException('Invalid stored attachment.');
            }
            $bytes = base64_decode($file['data'], true);
            if ($bytes === false || self::record($file['name'], $bytes) !== $file) {
                throw new RuntimeException('Stored attachment integrity failure.');
            }
        }
        return $files;
    }

    private static function createDocument(CommonITILObject $ticket, CommonDBTM $nativeObject, array $file): void
    {
        global $DB;
        $tmp = realpath(GLPI_TMP_DIR);
        $public = realpath(GLPI_ROOT . '/public');
        if (!$tmp || !$public || $tmp === $public || str_starts_with($tmp, $public . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('Unsafe attachment temporary directory.');
        }
        $prefix = 'scheduledsend-' . bin2hex(random_bytes(16)) . '-';
        $tempName = $prefix . $file['name'];
        $path = $tmp . DIRECTORY_SEPARATOR . $tempName;
        // Exclusive creation, private permissions and no caller-supplied path.
        $mask = umask(0077);
        try {
            $handle = fopen($path, 'xb');
        } finally {
            umask($mask);
        }
        if ($handle === false) {
            throw new RuntimeException('Unable to create attachment temporary file.');
        }
        try {
            try {
                $bytes = base64_decode($file['data'], true);
                if (!is_string($bytes) || fwrite($handle, $bytes) !== strlen($bytes) || !fflush($handle)) {
                    throw new RuntimeException('Unable to stage attachment.');
                }
            } finally {
                fclose($handle);
            }
            $doc = new Document();
            $input = [
                'entities_id' => (int)$ticket->fields['entities_id'],
                'is_recursive' => 0,
                'itemtype' => get_class($nativeObject),
                'items_id' => $nativeObject->getID(),
                'is_private' => 0,
                'name' => $file['name'],
                '_filename' => [$tempName],
                '_prefix_filename' => [$prefix],
                '_only_if_upload_succeed' => 1,
            ];
            if (!$doc->can(-1, CREATE, $input)) {
                throw new RuntimeException('Native document creation not authorized.');
            }
            $docId = $doc->add($input);
            if (
                !$docId || !$doc->getFromDB($docId)
                || $doc->fields['filename'] !== $file['name'] || (int)$doc->fields['filesize'] !== $file['size']
                || !hash_equals(sha1($bytes), (string)$doc->fields['sha1sum'])
                || (int)$doc->fields['entities_id'] !== (int)$ticket->fields['entities_id']
                || (int)$doc->fields['users_id'] !== (int)Session::getLoginUserID()
                || (int)$doc->fields['is_recursive'] !== 0
            ) {
                throw new RuntimeException('Native document verification failed.');
            }
            $docRoot = realpath(GLPI_DOC_DIR);
            $storedPath = realpath(GLPI_DOC_DIR . DIRECTORY_SEPARATOR . $doc->fields['filepath']);
            if (
                !$docRoot || !$storedPath || !str_starts_with($storedPath, $docRoot . DIRECTORY_SEPARATOR)
                || !is_file($storedPath) || filesize($storedPath) !== $file['size']
                || !hash_equals($file['sha256'], (string)hash_file('sha256', $storedPath))
            ) {
                throw new RuntimeException('Native file verification failed.');
            }
            $links = $DB->request(['FROM' => 'glpi_documents_items', 'WHERE' => [
                'documents_id' => (int)$docId,
                'itemtype' => get_class($nativeObject), 'items_id' => $nativeObject->getID(), 'is_private' => 0,
                'users_id' => Session::getLoginUserID(),
            ]]);
            if (count($links) !== 1) {
                throw new RuntimeException('Native document relation verification failed.');
            }
        } finally {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }
}
