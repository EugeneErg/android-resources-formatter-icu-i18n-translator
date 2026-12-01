<?php

declare(strict_types=1);

namespace EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Resources;

/**
 * <string-array name="…"><item>…</item>…</string-array>.
 */
final readonly class StringArrayResource
{
    /**
     * @param list<string> $items texts, see StringResource
     */
    public function __construct(
        public string $name,
        public array $items,
    ) {
    }
}
