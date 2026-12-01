<?php

declare(strict_types=1);

namespace EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Xml;

use DOMDocument;
use DOMElement;
use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Exceptions\AndroidResourceException;
use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Resources\PluralsResource;
use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Resources\StringArrayResource;
use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Resources\StringResource;

use const LIBXML_NONET;

/**
 * The translatable texts of an Android resources file.
 *
 * Left out, as they are not texts to translate: translatable="false", references to
 * other resources ("@string/app_name", "?attr/…"), and every other resource type
 * (dimen, color, integer-array…). External entities are never loaded.
 */
final readonly class ResourcesReader
{
    private static function isReference(DOMElement $element): bool
    {
        return preg_match('/^\\s*[@?]/', $element->textContent) === 1 && $element->getElementsByTagName('*')->length === 0;
    }

    /**
     * @return array<string, string>
     */
    private static function quantities(DOMElement $plurals): array
    {
        $items = [];

        foreach (self::items($plurals) as $item) {
            $items[$item->getAttribute('quantity')] = AndroidText::read($item);
        }

        return $items;
    }

    /**
     * @return list<DOMElement>
     */
    private static function items(DOMElement $parent): array
    {
        $items = [];

        foreach ($parent->childNodes as $node) {
            if ($node instanceof DOMElement && $node->nodeName === 'item') {
                $items[] = $node;
            }
        }

        return $items;
    }

    /**
     * @return list<PluralsResource|StringArrayResource|StringResource>
     *
     * @throws AndroidResourceException
     */
    public function read(string $xml): array
    {
        $document = new DOMDocument();

        if ($xml === '' || !@$document->loadXML($xml, LIBXML_NONET) || $document->documentElement?->nodeName !== 'resources') {
            throw new AndroidResourceException('Not an Android resources file: the root must be <resources>.');
        }

        $resources = [];

        foreach ($document->documentElement->childNodes as $node) {
            if (!$node instanceof DOMElement || $node->getAttribute('name') === '' || $node->getAttribute('translatable') === 'false') {
                continue;
            }

            $name = $node->getAttribute('name');
            $resource = match ($node->nodeName) {
                'string' => self::isReference($node) ? null : new StringResource($name, AndroidText::read($node), $node->getAttribute('formatted') !== 'false'),
                'plurals' => new PluralsResource($name, self::quantities($node)),
                'string-array' => new StringArrayResource($name, array_map(AndroidText::read(...), self::items($node))),
                default => null,
            };

            if ($resource !== null) {
                $resources[] = $resource;
            }
        }

        return $resources;
    }
}
