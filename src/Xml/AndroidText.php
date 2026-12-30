<?php

declare(strict_types=1);

namespace EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Xml;

use DOMCdataSection;
use DOMDocument;
use DOMDocumentFragment;
use DOMElement;
use DOMEntity;
use DOMEntityReference;
use DOMNode;
use DOMText;
use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Exceptions\AndroidResourceException;

use function assert;
use function count;
use function sprintf;
use function strlen;

use const ENT_NOQUOTES;
use const ENT_QUOTES;
use const ENT_XML1;
use const LIBXML_NONET;

/**
 * The text of a string resource, as Android reads it.
 *
 * Read: escapes are resolved (\' \" \\ \n \t \@ \? \uXXXX), whitespace collapses
 * outside "double quotes" like aapt does, inline markup (<b>, <a href>, <xliff:g>)
 * and XML entities stay — so the result is the XML of the content without Android
 * escapes, e.g. "Don't <b>stop</b> &amp; go".
 *
 * Write: the reverse; apostrophes and quotes are always escaped (an unescaped
 * apostrophe breaks the build), spaces that aapt would collapse become \u0020.
 */
final class AndroidText
{
    public const XLIFF_NAMESPACE = 'urn:oasis:names:tc:xliff:document:1.2';

    /**
     * a space that aapt keeps.
     */
    private const SPACE = '\\u0020';

    /**
     * stands for a space produced by collapsing until the ends are trimmed.
     */
    private const COLLAPSED = "\u{E000}";

    /**
     * Control characters while a text is XML, which has no form for them: U+0001 is U+FDD1, one of the 32 characters
     * Unicode keeps free for a program's own use. In the file they are `\u0001`.
     */
    private const CONTROL = 0xFDD0;

    public static function read(DOMElement $element): string
    {
        $text = self::readChildren($element);
        $text = trim($text, self::COLLAPSED);

        return str_replace(self::COLLAPSED, ' ', $text);
    }

    /**
     * The content as nodes of $document; markup that is not well-formed (a provider
     * broke a tag) is written as text, so the file still builds.
     */
    public static function write(string $text, DOMDocument $document): DOMDocumentFragment
    {
        $source = new DOMDocument();
        // a tab and a line feed stay; XML reads a carriage return as a line feed
        $text = (string) preg_replace_callback('/[\\x00-\\x08\\x0B-\\x1F]/', static fn (array $match): string => mb_chr(self::CONTROL + mb_ord($match[0])), $text);
        $wrapped = '<r xmlns:xliff="' . self::XLIFF_NAMESPACE . '">' . $text . '</r>';

        if (!@$source->loadXML($wrapped, LIBXML_NONET) || $source->documentElement === null) {
            $source->loadXML('<r>' . htmlspecialchars($text, ENT_NOQUOTES|ENT_XML1) . '</r>', LIBXML_NONET);
        }

        $fragment = $document->createDocumentFragment();
        $root = $source->documentElement;
        assert($root instanceof DOMElement);
        $nodes = iterator_to_array($root->childNodes);
        $last = count($nodes) - 1;

        foreach ($nodes as $position => $node) {
            $fragment->appendChild(self::writeNode($node, $document, $position === 0, $position === $last));
        }

        return $fragment;
    }

    /**
     * Android escaping of one piece of text.
     */
    public static function escape(string $text, bool $atStart = true, bool $atEnd = true): string
    {
        $escaped = strtr($text, ['\\' => '\\\\', "\n" => '\\n', "\t" => '\\t', "'" => "\\'", '"' => '\\"']);

        $escaped = (string) preg_replace_callback('/[\\x{FDD0}-\\x{FDEF}]/u', static fn (array $match): string => sprintf('\\u%04x', mb_ord($match[0]) - self::CONTROL), $escaped);

        if ($atStart && ($escaped[0] ?? '') === '@' || $atStart && ($escaped[0] ?? '') === '?') {
            $escaped = '\\' . $escaped;
        }

        // aapt collapses runs of spaces and trims the ends; keep them as \u0020
        $escaped = (string) preg_replace_callback('/ {2,}/', static fn (array $m): string => ' ' . str_repeat(self::SPACE, strlen($m[0]) - 1), $escaped);

        if ($atStart && str_starts_with($escaped, ' ')) {
            $escaped = self::SPACE . substr($escaped, 1);
        }

        if ($atEnd && str_ends_with($escaped, ' ')) {
            $escaped = substr($escaped, 0, -1) . self::SPACE;
        }

        return $escaped;
    }

    /**
     * Android unescaping of one piece of text, whitespace collapsed outside double quotes.
     */
    public static function unescape(string $text): string
    {
        $result = '';
        $quoted = false;
        $length = mb_strlen($text);

        for ($i = 0; $i < $length; ++$i) {
            $char = mb_substr($text, $i, 1);

            if ($char === '\\' && $i + 1 < $length) {
                $next = mb_substr($text, ++$i, 1);

                if ($next === 'u' && preg_match('/^[0-9a-fA-F]{4}$/', mb_substr($text, $i + 1, 4)) === 1) {
                    $result .= mb_chr((int) hexdec(mb_substr($text, $i + 1, 4)));
                    $i += 4;
                } else {
                    $result .= match ($next) {
                        'n' => "\n",
                        't' => "\t",
                        default => $next,
                    };
                }
            } elseif ($char === '"') {
                $quoted = !$quoted;
            } elseif (!$quoted && preg_match('/\\s/', $char) === 1) {
                if (!str_ends_with($result, self::COLLAPSED)) {
                    $result .= self::COLLAPSED;
                }
            } else {
                $result .= $char;
            }
        }

        return $result;
    }

    private static function readChildren(DOMNode $node): string
    {
        $text = '';

        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMCdataSection) {
                $text .= '<![CDATA[' . $child->data . ']]>';
            } elseif ($child instanceof DOMText) {
                $text .= htmlspecialchars(self::unescape($child->data), ENT_NOQUOTES|ENT_XML1);
            } elseif ($child instanceof DOMEntityReference) {
                $text .= self::readChildren(self::entity($child));
            } elseif ($child instanceof DOMElement) {
                $text .= '<' . $child->nodeName;

                foreach ($child->attributes as $attribute) {
                    $text .= ' ' . $attribute->nodeName . '="' . htmlspecialchars($attribute->value, ENT_QUOTES|ENT_XML1) . '"';
                }

                $inner = self::readChildren($child);
                $text .= $inner === '' ? '/>' : '>' . $inner . '</' . $child->nodeName . '>';
            }
            // comments and processing instructions are not part of the text
        }

        return $text;
    }

    /**
     * What a reference to an entity of the DOCTYPE stands for: `&app_name;` is shown as its value.
     */
    private static function entity(DOMEntityReference $reference): DOMNode
    {
        $entity = $reference->ownerDocument?->doctype?->entities->getNamedItem($reference->nodeName);

        return $entity instanceof DOMEntity && $entity->hasChildNodes()
            ? $entity
            : throw new AndroidResourceException('&' . $reference->nodeName . '; has no text in this file.');
    }

    private static function writeNode(DOMNode $node, DOMDocument $document, bool $atStart, bool $atEnd): DOMNode
    {
        if ($node instanceof DOMCdataSection) {
            return $document->createCDATASection($node->data);
        }

        if ($node instanceof DOMText) {
            return $document->createTextNode(self::escape($node->data, $atStart, $atEnd));
        }

        assert($node instanceof DOMElement);
        $element = $node->namespaceURI === null
            ? $document->createElement($node->nodeName)
            : $document->createElementNS($node->namespaceURI, $node->nodeName);

        foreach ($node->attributes as $attribute) {
            $element->setAttribute($attribute->nodeName, $attribute->value);
        }

        foreach ($node->childNodes as $child) {
            $element->appendChild(self::writeNode($child, $document, false, false));
        }

        return $element;
    }
}
