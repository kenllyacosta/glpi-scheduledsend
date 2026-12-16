<?php
/** Test double ONLY: standalone allowlist tests do not claim to exercise GLPI's sanitizer. */
namespace Glpi\RichText;
if (PHP_SAPI !== 'cli') { exit; }
final class RichText
{
    public static function getSafeHtml(?string $content, bool $encode_output = false): string
    {
        return $content ?? '';
    }
}
