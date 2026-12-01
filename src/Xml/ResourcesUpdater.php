<?php

declare(strict_types=1);

namespace EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Xml;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Resources\PluralsResource;
use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Resources\StringArrayResource;
use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Resources\StringResource;

use function assert;

/**
 * Writes resources into a strings.xml as it is: comments, tools: and other attributes,
 * resources not to translate (translatable="false", references, dimens…) and the order stay.
 *
 * - A resource that already says the same (as the formatter reads it) is not touched, its
 *   escaping, CDATA and printf positions included.
 * - A changed one keeps its element and attributes and gets new content; one that changed
 *   its kind (string to plurals) is replaced.
 * - Resources no longer in the source are removed, new ones are written after the resource
 *   before them in the source.
 */
final readonly class ResourcesUpdater
{
    private const INDENT = "\n    ";

    public function __construct(private ResourcesReader $reader = new ResourcesReader())
    {
    }

    /**
     * Removes an element with the whitespace before it, so no empty line is left.
     */
    private static function remove(DOMNode $node): void
    {
        $previous = $node->previousSibling;

        if ($previous instanceof DOMText && trim($previous->data) === '') {
            $previous->parentNode?->removeChild($previous);
        }

        $node->parentNode?->removeChild($node);
    }

    private static function firstElement(DOMElement $root): DOMElement|null
    {
        foreach ($root->childNodes as $node) {
            if ($node instanceof DOMElement) {
                return $node;
            }
        }

        return null;
    }

    /**
     * @param list<PluralsResource|StringArrayResource|StringResource> $resources
     * @param callable(PluralsResource|StringArrayResource|StringResource, PluralsResource|StringArrayResource|StringResource): bool $same
     *                                                                                                                                     whether two resources say the same
     */
    public function update(string $xml, array $resources, callable $same): string
    {
        $root = ResourcesReader::load($xml);
        $document = $root->ownerDocument;
        assert($document instanceof DOMDocument);
        $byName = [];

        foreach ($resources as $resource) {
            $byName[$resource->name] = $resource;
        }

        $elements = [];

        foreach (iterator_to_array($root->childNodes) as $node) {
            $current = $node instanceof DOMElement ? $this->reader->resource($node) : null;

            if (!$node instanceof DOMElement || $current === null) {
                continue; // not a text to translate: it stays
            }

            $resource = $byName[$current->name] ?? null;

            if ($resource === null) {
                self::remove($node);
            } else {
                $elements[$current->name] = $resource::class !== $current::class || !$same($current, $resource)
                    ? $this->replace($root, $node, $current, $resource)
                    : $node;
            }
        }

        // a new resource goes after the one before it in the source, as the source orders them
        $anchor = null;

        foreach ($resources as $resource) {
            $anchor = $elements[$resource->name] ?? $this->insert($root, $resource, $anchor);
        }

        return (string) $document->saveXML();
    }

    /**
     * Writes a resource on a line of its own after $anchor, or before the first element of the file.
     */
    private function insert(DOMElement $root, PluralsResource|StringArrayResource|StringResource $resource, DOMElement|null $anchor): DOMElement
    {
        $document = $root->ownerDocument;
        assert($document instanceof DOMDocument);
        $this->declareXliff($root, $resource);
        $element = ResourcesWriter::element($document, $resource);
        $first = $anchor === null ? self::firstElement($root) : null;

        if ($first !== null) {
            // before the first element: the element, then the indentation of the one it precedes
            $root->insertBefore($element, $first);
            $root->insertBefore($document->createTextNode(self::INDENT), $first);
        } else {
            $closing = $root->lastChild;

            if (!$closing instanceof DOMText || trim($closing->data) !== '') {
                $closing = $document->createTextNode("\n");
                $root->appendChild($closing);
            }

            $at = $anchor === null ? $closing : $anchor->nextSibling;
            $root->insertBefore($document->createTextNode(self::INDENT), $at);
            $root->insertBefore($element, $at);
        }

        ResourcesWriter::content($element, $resource);

        return $element;
    }

    private function replace(
        DOMElement $root,
        DOMElement $element,
        PluralsResource|StringArrayResource|StringResource $current,
        PluralsResource|StringArrayResource|StringResource $resource,
    ): DOMElement {
        $this->declareXliff($root, $resource);

        if ($current::class !== $resource::class) {
            $document = $root->ownerDocument;
            assert($document instanceof DOMDocument);
            $new = ResourcesWriter::element($document, $resource);
            $root->replaceChild($new, $element);
            ResourcesWriter::content($new, $resource);

            return $new;
        }

        while ($element->firstChild !== null) {
            $element->removeChild($element->firstChild);
        }

        ResourcesWriter::content($element, $resource);

        return $element;
    }

    private function declareXliff(DOMElement $root, PluralsResource|StringArrayResource|StringResource $resource): void
    {
        if (ResourcesWriter::usesXliffNamespace($resource) && $root->lookupNamespaceURI('xliff') === null) {
            $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xliff', AndroidText::XLIFF_NAMESPACE);
        }
    }
}
