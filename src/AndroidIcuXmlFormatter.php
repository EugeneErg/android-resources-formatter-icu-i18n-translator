<?php

declare(strict_types=1);

namespace EugeneErg\AndroidResourcesFormatterIcuI18nTranslator;

use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Exceptions\AndroidResourceException;
use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Resources\PluralsResource;
use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Resources\StringArrayResource;
use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Resources\StringResource;
use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Xml\ResourcesReader;
use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Xml\ResourcesUpdater;
use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Xml\ResourcesWriter;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\FileLanguages;
use EugeneErg\IcuI18nTranslator\MergingFormatterInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Plural;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\Exceptions\ExceptionInterface;
use EugeneErg\ICUMessageFormatParser\Parser;
use Throwable;

/**
 * Android resources whose strings are ICU messages, formatted by the app with
 * android.icu.text.MessageFormat (API 24+): "{count, plural, one {# file} other {# files}}".
 *
 * The XML side (escapes, markup, translatable="false") is the same as in AndroidXmlFormatter;
 * the texts are taken as ICU as they are. A <plurals> element, if present, becomes an ICU
 * plural named after the resource; every message is written as a <string>.
 */
final readonly class AndroidIcuXmlFormatter implements MergingFormatterInterface
{
    public function __construct(
        private Parser $parser = new Parser(),
        private ResourcesReader $reader = new ResourcesReader(),
        private ResourcesWriter $writer = new ResourcesWriter(),
        private ResourcesUpdater $updater = new ResourcesUpdater(),
    ) {
    }

    private static function same(FilePathContainer|Types $first, FilePathContainer|Types $second): bool
    {
        if ($first instanceof Types || $second instanceof Types) {
            return $first instanceof Types && $second instanceof Types && (string) $first === (string) $second;
        }

        return array_map('strval', array_filter($first->children, static fn (FilePathContainer|Types $item): bool => $item instanceof Types))
            === array_map('strval', array_filter($second->children, static fn (FilePathContainer|Types $item): bool => $item instanceof Types));
    }

    public function languages(): FileLanguages
    {
        return FileLanguages::One;
    }

    public function parse(string $content, string $locale): TranslationFile
    {
        $children = [];

        foreach ($this->reader->read($content) as $resource) {
            try {
                $children[$resource->name] = $this->messageOf($resource);
            } catch (ExceptionInterface $exception) {
                throw AndroidResourceException::forKey($resource->name, $exception);
            }
        }

        return TranslationFile::single($locale, new FilePathContainer($children));
    }

    public function format(TranslationFile $file): string
    {
        return $this->writer->write($this->resources($file));
    }

    /**
     * The file as it is, with the texts of $file written in: comments, attributes and resources
     * not to translate stay, a resource that says the same is not touched.
     */
    public function formatOver(TranslationFile $file, string $base): string
    {
        return $this->updater->update(
            $base,
            $this->resources($file),
            function (PluralsResource|StringArrayResource|StringResource $current, PluralsResource|StringArrayResource|StringResource $new): bool {
                try {
                    return self::same($this->messageOf($current), $this->messageOf($new));
                } catch (Throwable) {
                    return false; // a resource it cannot read is written anew
                }
            },
        );
    }

    /**
     * @return list<PluralsResource|StringArrayResource|StringResource>
     */
    private function resources(TranslationFile $file): array
    {
        $resources = [];

        foreach ($file->first()->children as $name => $child) {
            $name = (string) $name;

            if ($child instanceof FilePathContainer) {
                $items = $child->children;
                ksort($items);

                if (!array_is_list($items)) {
                    throw new AndroidResourceException("\"{$name}\": a string-array has items 0, 1, 2…, not named keys.");
                }

                $resources[] = new StringArrayResource($name, array_map(static function (FilePathContainer|Types $item) use ($name): string {
                    return $item instanceof FilePathContainer
                        ? throw new AndroidResourceException("\"{$name}\": a string-array cannot contain another array.")
                        : (string) $item;
                }, $items));
            } else {
                $text = (string) $child;
                $resources[] = new StringResource($name, $text, !str_contains($text, '%'));
            }
        }

        return $resources;
    }

    private function messageOf(PluralsResource|StringArrayResource|StringResource $resource): FilePathContainer|Types
    {
        return match (true) {
            $resource instanceof StringResource => $this->parser->parse($resource->text),
            $resource instanceof PluralsResource => new Types([Plural::create($resource->name, array_map(
                fn (string $text): array => $this->parser->parse($text)->types,
                $resource->items,
            ))]),
            $resource instanceof StringArrayResource => new FilePathContainer(array_map($this->parser->parse(...), $resource->items)),
        };
    }
}
