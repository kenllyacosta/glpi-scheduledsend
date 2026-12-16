<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Scheduledsend;

use RuntimeException;

/** Local ClamAV INSTREAM client; no shell, network destination or uploaded filename is executed. */
final class ClamavScanner
{
    private const SOCKET = 'unix:///run/clamav/clamd.ctl';

    public static function available(): bool
    {
        $socket = '/run/clamav/clamd.ctl';
        // The GLPI account must not be able to replace the configured scanner.
        return function_exists('stream_socket_client')
            && is_dir(dirname($socket))
            && !is_writable(dirname($socket))
            && !is_link($socket)
            && @filetype($socket) === 'socket';
    }

    public static function assertClean(string $bytes): void
    {
        if (
            strlen($bytes) < 1 || strlen($bytes) > Attachments::MAX_FILE_BYTES
            || !self::available()
        ) {
            throw new RuntimeException('Attachment scanner unavailable.');
        }
        $stream = @stream_socket_client(self::SOCKET, $errno, $errstr, 3, STREAM_CLIENT_CONNECT);
        if ($stream === false) {
            throw new RuntimeException('Attachment scanner unavailable.');
        }
        try {
            if (!stream_set_timeout($stream, 8)) {
                throw new RuntimeException('Attachment scanner timeout configuration failed.');
            }
            self::writeAll($stream, "zINSTREAM\0");
            foreach (str_split($bytes, 32768) as $chunk) {
                self::writeAll($stream, pack('N', strlen($chunk)) . $chunk);
            }
            self::writeAll($stream, pack('N', 0));
            $response = '';
            while (!str_contains($response, "\0") && strlen($response) < 512) {
                $part = fread($stream, 512 - strlen($response));
                if (!is_string($part) || $part === '' || stream_get_meta_data($stream)['timed_out']) {
                    throw new RuntimeException('Attachment scanner did not provide a valid result.');
                }
                $response .= $part;
            }
            if (!self::acceptedResponse($response)) {
                throw new RuntimeException('Attachment scan refused.');
            }
        } finally {
            fclose($stream);
        }
    }

    /** Require the exact successful INSTREAM result; every other result fails closed. */
    public static function acceptedResponse(string $response): bool
    {
        return $response === "stream: OK\0";
    }

    private static function writeAll($stream, string $payload): void
    {
        $offset = 0;
        while ($offset < strlen($payload)) {
            $written = fwrite($stream, substr($payload, $offset));
            if (!is_int($written) || $written < 1 || stream_get_meta_data($stream)['timed_out']) {
                throw new RuntimeException('Attachment scanner write failed.');
            }
            $offset += $written;
        }
    }
}
