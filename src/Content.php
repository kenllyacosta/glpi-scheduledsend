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
        if (self::mentions($filtered) !== self::mentions($safe)) {
            throw new InvalidArgumentException('Rich-text mention was altered by the native sanitizer.');
        }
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
        if ($node->hasAttribute('data-user-mention') || $node->hasAttribute('data-user-id')) {
            // Native UserMention markup is the only data attribute we preserve. No
            // arbitrary DOM adornments, nested elements, labels or IDs are trusted.
            [$id, $label] = self::readMention($node);
            return self::mentionHtml($id, $label);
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

    /** @return array{int, string} Canonical GLPI 12.0.3 mention span. */
    private static function readMention(DOMElement $node): array
    {
        $id = $node->getAttribute('data-user-id');
        if (
            strtolower($node->tagName) !== 'span'
            || $node->getAttribute('data-user-mention') !== 'true'
            || !preg_match('/^[1-9][0-9]{0,9}$/D', $id)
            || (float)$id > 2147483647
            || ($node->hasAttribute('contenteditable') && $node->getAttribute('contenteditable') !== 'false')
        ) {
            throw new InvalidArgumentException('Invalid native mention.');
        }
        foreach ($node->childNodes as $child) {
            if (!$child instanceof DOMText) {
                throw new InvalidArgumentException('Invalid native mention label.');
            }
        }
        $label = $node->textContent;
        self::checkMentionLabel($label);
        return [(int)$id, $label];
    }

    private static function checkMentionLabel(string $label): void
    {
        if (
            !str_starts_with($label, '@') || strlen($label) > 512 || trim(substr($label, 1)) === ''
            || preg_match('/[\p{Cc}\p{Cf}]/u', $label) !== 0
        ) {
            throw new InvalidArgumentException('Invalid native mention label.');
        }
    }

    private static function mentionHtml(int $id, string $label): string
    {
        self::checkMentionLabel($label);
        return '<span contenteditable="false" data-user-mention="true" data-user-id="' . $id . '">'
            . self::escape($label) . '</span>';
    }

    /** @return array<int,string> Unique native mention IDs and labels in already sanitized HTML. */
    public static function mentions(string $safe): array
    {
        $mentions = [];
        preg_match_all('/<span contenteditable="false" data-user-mention="true" data-user-id="([1-9][0-9]{0,9})">([^<]*)<\/span>/', $safe, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $id = (int)$match[1];
            if (isset($mentions[$id]) || count($mentions) >= 20) {
                throw new InvalidArgumentException('Use each native mention once; at most 20 per message.');
            }
            $mentions[$id] = html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        return $mentions;
    }

    /** Remove authorization-bearing spans from an already sanitized draft or expired preview. */
    public static function withoutMentions(string $safe): string
    {
        // Label is already escaped by the sanitizer. Do not decode it into HTML.
        return preg_replace('/<span contenteditable="false" data-user-mention="true" data-user-id="[1-9][0-9]{0,9}">([^<]*)<\/span>/', '$1', $safe) ?? '';
    }

    /** Replace editor labels with names obtained from authorized native GLPI User records. */
    public static function withMentionLabels(string $safe, array $labels): string
    {
        $mentions = self::mentions($safe);
        if (array_keys($mentions) !== array_keys($labels)) {
            throw new InvalidArgumentException('Mention labels do not match the selected users.');
        }
        foreach ($mentions as $id => $label) {
            if (!is_string($labels[$id])) {
                throw new InvalidArgumentException('Invalid native mention label.');
            }
            $safe = str_replace(self::mentionHtml($id, $label), self::mentionHtml($id, '@' . $labels[$id]), $safe);
        }
        return self::sanitize($safe);
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
