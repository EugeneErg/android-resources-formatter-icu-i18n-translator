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
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Message;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\FileLanguages;
use EugeneErg\IcuI18nTranslator\Markup\Markup;
use EugeneErg\IcuI18nTranslator\MarkupFormatterInterface;
use EugeneErg\IcuI18nTranslator\MergingFormatterInterface;
use EugeneErg\IcuI18nTranslator\Syntax\TextSyntax;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\AbstractSelect;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Plural;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\Parser;
use EugeneErg\PrintfFormatParser\Dialect;
use EugeneErg\PrintfFormatParser\Exceptions\PrintfExceptionInterface;
use EugeneErg\PrintfFormatParser\Icu\IcuConverter;
use EugeneErg\PrintfFormatParser\PrintfParser;
use EugeneErg\PrintfFormatParser\Specifier;
use Throwable;

use function array_slice;
use function count;

/**
 * Native Android resources: printf strings ("%1$s", "%2$d"), <plurals> and <string-array>,
 * read and written as an app uses them with getString() and getQuantityString().
 *
 * - A printf argument N is the ICU variable {N-1}; numbers keep their exact printf format.
 * - <plurals name="x"> is {x, plural, …}: the quantity is a separate argument in Android,
 *   so the selector is named after the resource and the items keep their own arguments.
 * - A text without arguments ("50% off", formatted="false") is plain text.
 * - A plural inside a sentence is moved to the top, since <plurals> covers a whole string.
 * - What Android cannot express (select, two plurals, "=0", an offset, a printf format
 *   without an ICU equivalent) fails with the resource name instead of being changed.
 */
final readonly class AndroidXmlFormatter implements MarkupFormatterInterface, MergingFormatterInterface
{
    private IcuConverter $icu;

    private PrintfParser $printf;

    private TextSyntax $text;

    public function __construct(
        private Parser $parser = new Parser(),
        private ResourcesReader $reader = new ResourcesReader(),
        private ResourcesWriter $writer = new ResourcesWriter(),
        private ResourcesUpdater $updater = new ResourcesUpdater(),
    ) {
        $this->icu = new IcuConverter(Dialect::Java, $parser);
        $this->printf = new PrintfParser(Dialect::Java);
        $this->text = new TextSyntax($parser);
    }

    private static function same(FilePathContainer|Message $first, FilePathContainer|Message $second): bool
    {
        if ($first instanceof Message || $second instanceof Message) {
            return $first instanceof Message && $second instanceof Message && (string) $first->types === (string) $second->types;
        }

        return self::texts($first) === self::texts($second);
    }

    /**
     * @return array<string>
     */
    private static function texts(FilePathContainer $array): array
    {
        $texts = [];

        foreach ($array->children as $key => $item) {
            if ($item instanceof Message) {
                $texts[$key] = (string) $item->types;
            }
        }

        return $texts;
    }

    /**
     * Texts are XML: <b>, <a href>, <xliff:g> stay; <xliff:g> holds what is not translated.
     */
    public function markup(): Markup
    {
        return new Markup(['xliff:g']);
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
            } catch (PrintfExceptionInterface $exception) {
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

            try {
                $resources[] = $child instanceof FilePathContainer
                    ? new StringArrayResource($name, $this->arrayItems($child))
                    : $this->message($name, $child->types);
            } catch (Throwable $exception) {
                throw AndroidResourceException::forKey($name, $exception);
            }
        }

        return $resources;
    }

    private function messageOf(PluralsResource|StringArrayResource|StringResource $resource): FilePathContainer|Message
    {
        return match (true) {
            $resource instanceof StringResource => new Message($this->toIcu($resource->text, $resource->formatted)),
            $resource instanceof PluralsResource => new Message(new Types([Plural::create($resource->name, array_map(
                fn (string $text): array => $this->toIcu($text)->types,
                $resource->items,
            ))])),
            $resource instanceof StringArrayResource => new FilePathContainer(array_map(
                fn (string $text): Message => new Message($this->toIcu($text)),
                $resource->items,
            )),
        };
    }

    private function toIcu(string $text, bool $formatted = true): Types
    {
        if (!$formatted || !$this->printf->isFormat($text)) {
            return $this->text->toIcu($text, 'und');
        }

        $parts = $this->printf->parse($text);
        $takesArguments = array_filter($parts, static fn (Specifier|string $part): bool => $part instanceof Specifier && $part->takesArgument()) !== [];

        // "100%%" without arguments is shown as written by getString(): keep it as text
        return $takesArguments ? $this->parser->parse($this->icu->toIcu($text)) : $this->text->toIcu($text, 'und');
    }

    private function message(string $name, Types $types): PluralsResource|StringResource
    {
        $plural = $this->topPlural($types);

        if ($plural === null) {
            $text = $this->icu->fromIcu($types);

            return new StringResource($name, $text, $this->hasArguments($types) || !str_contains($text, '%'));
        }

        if ($plural->numbers !== [] || $plural->offset !== 0) {
            throw new AndroidResourceException('Android plurals have no exact numbers (=N) and no offset.');
        }

        $hash = preg_match('/^\\d+$/', $plural->value) === 1
            ? $this->parser->parse('{' . $plural->value . ', number, ::precision-integer group-off}')->types[0]
            : null;
        $items = [];

        foreach ($plural->getOptions() as $quantity => $option) {
            $option = $option->map(static function (ICUTypeInterface $type) use ($plural, $hash): ICUTypeInterface {
                if (!$plural->isHash($type)) {
                    return $type;
                }

                // "#" is the quantity, which a printf string can show only as one of its arguments
                return $hash ?? throw new AndroidResourceException("\"#\" of {{$plural->value}} has no printf argument; use a numbered selector like {0, plural, …}.");
            });
            $items[(string) $quantity] = $this->icu->fromIcu($option);
        }

        return new PluralsResource($name, $items);
    }

    /**
     * The message as one plural over the whole text: "{n, plural, one {# file} other {# files}} left"
     * becomes "{n, plural, one {# file left} other {# files left}}".
     */
    private function topPlural(Types $types): Plural|null
    {
        $selects = array_filter($types->types, static fn (ICUTypeInterface $type): bool => $type instanceof AbstractSelect);

        if ($selects === []) {
            return null;
        }

        $plural = reset($selects);

        if (count($selects) > 1 || !$plural instanceof Plural) {
            throw new AndroidResourceException('Android has a plural over a whole string only: no select, selectordinal or second plural. '
                . 'For these, write ICU strings with AndroidIcuXmlFormatter (android.icu.text.MessageFormat, API 24+).');
        }

        $position = (int) array_key_first($selects);
        $before = array_slice($types->types, 0, $position);
        $after = array_slice($types->types, $position + 1);

        return $before === [] && $after === []
            ? $plural
            : $plural->withOptions(array_map(
                static fn (Types $option): Types => new Types([...$before, ...$option->types, ...$after]),
                $plural->getOptions(),
            ));
    }

    private function hasArguments(Types $types): bool
    {
        return $types->getAllVariables() !== [];
    }

    /**
     * @return list<string>
     */
    private function arrayItems(FilePathContainer $array): array
    {
        $children = $array->children;
        ksort($children);

        if (!array_is_list($children)) {
            throw new AndroidResourceException('A string-array has items 0, 1, 2…, not named keys.');
        }

        return array_map(function (FilePathContainer|Message $item): string {
            if ($item instanceof FilePathContainer) {
                throw new AndroidResourceException('A string-array cannot contain another array.');
            }

            $types = $item->types;

            if ($this->topPlural($types) !== null) {
                throw new AndroidResourceException('A string-array item cannot be a plural.');
            }

            return $this->icu->fromIcu($types);
        }, $children);
    }
}
