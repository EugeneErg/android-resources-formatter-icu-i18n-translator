<?php

declare(strict_types=1);

namespace Tests\Support;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Message;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\Parser;

use function is_array;
use function is_string;

/**
 * Trees written as arrays of ICU strings, and back.
 */
final class Files
{
    /**
     * @param array<array-key, mixed>|FilePathContainer $data ICU strings, messages, arrays and containers
     */
    public static function file(array|FilePathContainer $data, string $locale = 'en'): TranslationFile
    {
        return TranslationFile::single($locale, self::tree($data));
    }

    /**
     * @return array<array-key, mixed>
     */
    public static function strings(FilePathContainer $tree): array
    {
        return array_map(
            static fn (FilePathContainer|Message $child): array|string => $child instanceof FilePathContainer ? self::strings($child) : (string) $child->types,
            $tree->children,
        );
    }

    /**
     * @param array<array-key, mixed>|FilePathContainer $data
     */
    private static function tree(array|FilePathContainer $data): FilePathContainer
    {
        $children = [];

        foreach ($data instanceof FilePathContainer ? $data->children : $data as $key => $value) {
            $children[$key] = match (true) {
                is_array($value), $value instanceof FilePathContainer => self::tree($value),
                $value instanceof Message => $value,
                $value instanceof Types => new Message($value),
                default => new Message((new Parser())->parse(is_string($value) ? $value : '')),
            };
        }

        return new FilePathContainer($children);
    }
}
