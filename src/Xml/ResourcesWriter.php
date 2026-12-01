<?php

declare(strict_types=1);

namespace EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Xml;

use DOMDocument;
use DOMElement;
use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Resources\PluralsResource;
use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Resources\StringArrayResource;
use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Resources\StringResource;

use function assert;

/**
 * An Android resources file, indented like Android Studio does, so that diffs stay readable.
 * The indentation is written by hand: libxml's formatOutput could touch mixed content.
 */
final readonly class ResourcesWriter
{
    private const INDENT = "\n    ";

    private static function usesXliff(PluralsResource|StringArrayResource|StringResource $resource): bool
    {
        $texts = $resource instanceof StringResource ? [$resource->text] : $resource->items;

        return array_filter($texts, static fn (string $text): bool => str_contains($text, '<xliff:')) !== [];
    }

    private static function fill(DOMElement $element, string $text): void
    {
        $document = $element->ownerDocument;
        assert($document instanceof DOMDocument);
        $fragment = AndroidText::write($text, $document);

        if ($fragment->hasChildNodes()) {
            $element->appendChild($fragment);
        }
    }

    /**
     * @param iterable<PluralsResource|StringArrayResource|StringResource> $resources
     */
    public function write(iterable $resources): string
    {
        $resources = [...$resources];
        $document = new DOMDocument('1.0', 'utf-8');
        $root = $document->createElement('resources');
        $document->appendChild($root);

        if (array_filter($resources, self::usesXliff(...)) !== []) {
            // declared once, before the texts that use it
            $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xliff', AndroidText::XLIFF_NAMESPACE);
        }

        foreach ($resources as $resource) {
            $element = $document->createElement(match (true) {
                $resource instanceof StringResource => 'string',
                $resource instanceof PluralsResource => 'plurals',
                $resource instanceof StringArrayResource => 'string-array',
            });
            $element->setAttribute('name', $resource->name);
            $root->appendChild($document->createTextNode(self::INDENT));
            $root->appendChild($element);

            if ($resource instanceof StringResource) {
                if (!$resource->formatted) {
                    $element->setAttribute('formatted', 'false');
                }

                self::fill($element, $resource->text);

                continue;
            }

            foreach ($resource->items as $quantity => $text) {
                $item = $document->createElement('item');

                if ($resource instanceof PluralsResource) {
                    $item->setAttribute('quantity', (string) $quantity);
                }

                $element->appendChild($document->createTextNode(self::INDENT . '    '));
                $element->appendChild($item);
                self::fill($item, $text);
            }

            $element->appendChild($document->createTextNode(self::INDENT));
        }

        $root->appendChild($document->createTextNode("\n"));

        return (string) $document->saveXML();
    }
}
