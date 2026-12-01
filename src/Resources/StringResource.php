<?php

declare(strict_types=1);

namespace EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Resources;

/**
 * <string name="…">…</string>.
 */
final readonly class StringResource
{
    /**
     * @param string $text the content as XML with Android escapes resolved: markup kept, entities kept
     * @param bool $formatted false for formatted="false": a "%" is plain text
     */
    public function __construct(
        public string $name,
        public string $text,
        public bool $formatted = true,
    ) {
    }
}
