<?php

declare(strict_types=1);

namespace EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Resources;

/**
 * <plurals name="…"><item quantity="one">…</item>…</plurals>.
 */
final readonly class PluralsResource
{
    /**
     * @param array<string, string> $items quantity (zero, one, two, few, many, other) => text, see StringResource
     */
    public function __construct(
        public string $name,
        public array $items,
    ) {
    }
}
