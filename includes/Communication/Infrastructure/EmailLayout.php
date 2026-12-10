<?php

declare(strict_types=1);

namespace Contexis\Events\Communication\Infrastructure;

use Dom\HTMLDocument;
use Dom\Element;
use Dom\Text;
use Dom\XPath;

final class EmailLayout
{
    public const PLACEHOLDER = '{{content}}';

    public static function fragment(string $html): HTMLDocument
    {
        return HTMLDocument::createFromString(
            '<!doctype html><html><head></head><body>' . $html . '</body></html>',
            LIBXML_NOERROR,
            'UTF-8',
        );
    }

    public static function placeholder(HTMLDocument $document): ?Text
    {
        if (substr_count($document->saveHtml(), self::PLACEHOLDER) !== 1) {
            return null;
        }

        $body = $document->body;
        if ($body === null) {
            return null;
        }

        $nodes = (new XPath($document))->query('.//text()', $body);
        foreach ($nodes as $node) {
            if ($node instanceof Text && str_contains($node->data, self::PLACEHOLDER)) {
                return $node;
            }
        }

        return null;
    }

    public static function compose(string $layout, string $content, bool $hasLogo = false): string
    {
        $contentDocument = self::fragment($content);
        foreach ($contentDocument->querySelectorAll('p:empty') as $paragraph) {
            $paragraph->append($contentDocument->createElement('br'));
        }

        $document = self::fragment($layout);
        $placeholder = self::placeholder($document);
        $body = $document->body;
        if ($placeholder === null || $body === null) {
            return $contentDocument->saveHtml($contentDocument->body);
        }

        self::replaceLogoPlaceholders($document, $hasLogo);
        $placeholder = self::placeholder($document);
        if ($placeholder === null) {
            return $contentDocument->saveHtml($contentDocument->body);
        }

        $parent = $placeholder->parentNode;
        if ($parent instanceof Element && $parent->localName === 'p'
            && $contentDocument->querySelector('p, div, table, ul, ol, h1, h2, h3, h4, h5, h6') !== null) {
            // Block content cannot be nested inside a paragraph in an email layout.
            $container = $document->createElement('div');
            foreach ($parent->attributes as $attribute) {
                $container->setAttribute($attribute->name, $attribute->value);
            }
            $container->append(...iterator_to_array($parent->childNodes));
            $parent->replaceWith($container);
        }

        [$before, $after] = explode(self::PLACEHOLDER, $placeholder->data, 2);
        $fragment = $document->createDocumentFragment();
        $fragment->append($before);
        foreach ($contentDocument->body->childNodes ?? [] as $node) {
            $fragment->append($document->importNode($node, true));
        }
        $fragment->append($after);
        $placeholder->replaceWith($fragment);

        return $document->saveHtml($body);
    }

    private static function replaceLogoPlaceholders(HTMLDocument $document, bool $hasLogo): void
    {
        $nodes = (new XPath($document))->query('.//text()[contains(., "{{logo}}")] ', $document->body);
        foreach ($nodes as $node) {
            if (!$node instanceof Text) {
                continue;
            }

            $parts = explode('{{logo}}', $node->data);
            $fragment = $document->createDocumentFragment();
            foreach ($parts as $index => $part) {
                if ($index > 0 && $hasLogo) {
                    $image = $document->createElement('img');
                    $image->setAttribute('src', 'cid:' . WpEmailLogo::CONTENT_ID);
                    $image->setAttribute('alt', 'Logo');
                    $image->setAttribute('width', '90');
                    $image->setAttribute('style', 'display:block;width:90px;max-width:100%;height:auto;border:0;');
                    $fragment->append($image);
                }
                $fragment->append($part);
            }
            $node->replaceWith($fragment);
        }
    }
}
