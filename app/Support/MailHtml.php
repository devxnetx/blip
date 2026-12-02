<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

class MailHtml
{
    private const ALLOWED = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 'a', 'ul', 'ol', 'li', 'h2', 'h3', 'blockquote', 'img'];

    public static function clean(string $html): string
    {
        $html = str_replace("\0", '', $html);
        $document = new DOMDocument();
        $errors = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>', LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($errors);

        $body = $document->getElementsByTagName('body')->item(0);

        if (! $body instanceof DOMElement) {
            return '';
        }

        foreach (['script', 'style', 'iframe', 'object', 'embed'] as $tag) {
            foreach (iterator_to_array($document->getElementsByTagName($tag)) as $unsafe) {
                $unsafe->parentNode?->removeChild($unsafe);
            }
        }

        self::scrub($body);

        $clean = '';

        foreach ($body->childNodes as $child) {
            $clean .= $document->saveHTML($child);
        }

        return trim($clean);
    }

    public static function isEmpty(string $html): bool
    {
        $text = html_entity_decode(strip_tags(self::clean($html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(str_replace("\xc2\xa0", ' ', $text)) === '' && ! str_contains(self::clean($html), '<img');
    }

    private static function scrub(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            self::scrub($child);
            $tag = strtolower($child->tagName);

            if (! in_array($tag, self::ALLOWED, true)) {
                while ($child->firstChild !== null) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);

                continue;
            }

            $keep = match ($tag) {
                'a' => ['href'],
                'img' => ['src', 'alt'],
                default => [],
            };

            $attributes = [];

            foreach ($child->attributes ?? [] as $attribute) {
                $attributes[] = $attribute->name;
            }

            foreach ($attributes as $name) {
                if (! in_array(strtolower($name), $keep, true)) {
                    $child->removeAttribute($name);
                }
            }

            if ($tag === 'a' && ! self::safeUrl($child->getAttribute('href'))) {
                $child->removeAttribute('href');
            }

            if ($tag === 'img' && ! self::safeUrl($child->getAttribute('src'))) {
                $child->parentNode?->removeChild($child);
            }
        }
    }

    private static function safeUrl(string $url): bool
    {
        return (bool) preg_match('#^https://#i', trim($url));
    }
}
