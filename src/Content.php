<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use Glpi\RichText\RichText;
use InvalidArgumentException;
use RuntimeException;

/** Treat stored HTML and legacy plaintext as distinct, untrusted formats. */
final class Content
{
    private const TAGS = ['p', 'br', 'div', 'span', 'strong', 'b', 'em', 'i', 'u', 's', 'strike',
        'blockquote', 'pre', 'code', 'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'table', 'caption', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'a', 'hr', 'sub', 'sup'];
    private const VOID = ['br', 'hr'];
    private const REJECT = ['img', 'picture', 'video', 'audio', 'source', 'iframe', 'object', 'embed',
        'svg', 'math', 'script', 'style', 'link', 'form', 'input', 'button', 'textarea'];

    public static function sanitize(string $value): string
    {
        Policy::text($value);
        if (!class_exists(RichText::class) || !method_exists(RichText::class, 'getSafeHtml')) {
            throw new RuntimeException('GLPI rich-text sanitizer unavailable.');
        }
        // Reject uploaded or embedded files before the core sanitizer can remove them silently.
        $filtered = self::allowlist($value);
        $safe = self::allowlist(RichText::getSafeHtml($filtered));
        $visible = html_entity_decode(strip_tags($safe), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (preg_match('/[\p{L}\p{N}\p{P}\p{S}]/u', $visible) !== 1 || strlen($safe) > Policy::MAX_BYTES) {
            throw new InvalidArgumentException('Empty or oversized rich text.');
        }
        return $safe;
    }

    public static function editorValue(array $row): string
    {
        if (($row['body'] ?? '') === '') {
            return '';
        }
        $body = base64_decode((string)$row['body'], true);
        if ($body === false) {
            throw new RuntimeException('Invalid stored body.');
        }
        return match ($row['body_format'] ?? 'text') {
            'text' => Policy::html($body),
            'html' => self::sanitize($body),
            default => throw new RuntimeException('Unsupported body format.'),
        };
    }

    public static function render(array $row): string
    {
        return self::editorValue($row);
    }

    /** Defense in depth; no images, remote resources, inline styles or event handlers. */
    private static function allowlist(string $html): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            if (!$doc->loadHTML('<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>' . $html . '</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
                throw new InvalidArgumentException('Invalid HTML.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $out = '';
        $body = $doc->getElementsByTagName('body')->item(0);
        if (!$body) {
            throw new InvalidArgumentException('Invalid HTML body.');
        }
        foreach ($body->childNodes as $child) {
            $out .= self::node($child, 0);
        }
        return $out;
    }

    private static function node(DOMNode $node, int $depth): string
    {
        if ($depth > 48) {
            throw new InvalidArgumentException('HTML nesting too deep.');
        }
        if ($node instanceof DOMText) {
            return self::escape($node->nodeValue ?? '');
        }
        if (!$node instanceof DOMElement) {
            return '';
        }
        $tag = strtolower($node->tagName);
        if (in_array($tag, self::REJECT, true)) {
            throw new InvalidArgumentException('Embedded resources and active content are not supported.');
        }
        $inside = '';
        foreach ($node->childNodes as $child) {
            $inside .= self::node($child, $depth + 1);
        }
        if (!in_array($tag, self::TAGS, true)) {
            return $inside;
        }
        // TinyMCE sometimes emits semantic formatting as CSS on spans. Convert only
        // exact known declarations; never emit the supplied style attribute.
        $styles = [];
        foreach (explode(';', strtolower($node->getAttribute('style'))) as $declaration) {
            $parts = explode(':', $declaration, 2);
            if (count($parts) !== 2) {
                continue;
            }
            $property = trim($parts[0]);
            $value = trim($parts[1]);
            if (
                ($property === 'text-decoration' || $property === 'text-decoration-line')
                && preg_match('/^(?:underline|line-through)(?:\s+(?:underline|line-through))*$/D', $value)
            ) {
                if (str_contains($value, 'underline')) {
                    $styles['u'] = true;
                }
                if (str_contains($value, 'line-through')) {
                    $styles['s'] = true;
                }
            }
            if ($property === 'font-weight' && in_array($value, ['bold','600','700','800','900'], true)) {
                $styles['strong'] = true;
            }
            if ($property === 'font-style' && $value === 'italic') {
                $styles['em'] = true;
            }
        }
        foreach (array_keys($styles) as $semantic) {
            $inside = '<' . $semantic . '>' . $inside . '</' . $semantic . '>';
        }
        $attrs = '';
        if ($tag === 'a' && $node->hasAttribute('href')) {
            $href = trim($node->getAttribute('href'));
            // Explicit schemes only; no relative, javascript, data or credential-bearing links.
            if (
                preg_match('~^(?:https?://|mailto:)~i', $href) === 1
                && !preg_match('/[\x00-\x20\x7f]/', $href)
                && !str_contains($href, chr(92))
            ) {
                $parts = parse_url($href);
                if (
                    is_array($parts) && !isset($parts['user']) && !isset($parts['pass'])
                    && (strtolower($parts['scheme'] ?? '') === 'mailto' || !empty($parts['host']))
                ) {
                    $attrs = ' href="' . self::escape($href) . '" rel="noopener noreferrer"';
                }
            }
        }
        if (in_array($tag, ['td', 'th'], true)) {
            foreach (['colspan', 'rowspan'] as $attr) {
                $value = filter_var($node->getAttribute($attr), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 50]]);
                if ($value !== false) {
                    $attrs .= ' ' . $attr . '="' . $value . '"';
                }
            }
        }
        return in_array($tag, self::VOID, true) ? '<' . $tag . '>' : '<' . $tag . $attrs . '>' . $inside . '</' . $tag . '>';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
