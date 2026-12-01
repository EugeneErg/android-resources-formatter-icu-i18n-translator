<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\AndroidXmlFormatter;
use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Exceptions\AndroidResourceException;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use MessageFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class AndroidXmlFormatterTest extends TestCase
{
    /**
     * @return array<string, list<string>|string>
     */
    private static function strings(FilePathContainer $file): array
    {
        $result = [];

        foreach ($file->children as $key => $child) {
            $result[(string) $key] = $child instanceof FilePathContainer
                ? array_values(array_map(static fn (FilePathContainer|string|Types $item): string => $item instanceof FilePathContainer ? '' : (string) $item, $child->children))
                : (string) $child;
        }

        return $result;
    }

    private static function message(FilePathContainer|string|Types $child): string
    {
        self::assertNotInstanceOf(FilePathContainer::class, $child);

        return (string) $child;
    }

    private static function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/fixtures/' . $name);
    }

    #[Test]
    public function aRealFileIsReadAsIcu(): void
    {
        $file = (new AndroidXmlFormatter())->parse(self::fixture('strings.xml'));

        $this->assertSame([
            'dont' => "Don''t \"quote\" me\nplease",
            'bold' => 'Hello <b>{0}</b>!',
            'cdata' => '<![CDATA[<a href="https://example.com">link</a>]]>',
            'sale' => '50% off',
            'literal' => '%s is not a placeholder',
            'spaces' => '  two  spaces  ',
            'tom' => 'Tom &amp; Jerry',
            'welcome' => 'Welcome, <xliff:g id="name" example="Bob">{0}</xliff:g>!',
            'money' => 'Total: {0, number, ::.00 group-off rounding-mode-half-up}',
            'unindexed' => '{0} has {1, number, ::precision-integer group-off} new',
            'items_count' => '{items_count, plural, one {{0, number, ::precision-integer ,_} item} other {{0, number, ::precision-integer ,_} items}}',
            'days' => ['Mon', "Tue''s"],
        ], self::strings($file));
    }

    #[Test]
    public function aRealFileIsWrittenBackNatively(): void
    {
        $formatter = new AndroidXmlFormatter();
        $written = $formatter->format($formatter->parse(self::fixture('strings.xml')));

        $this->assertSame(self::fixture('strings.expected.xml'), $written);
        $this->assertSame($written, $formatter->format($formatter->parse($written)), 'a written file reads and writes the same');
    }

    #[Test]
    public function readMessagesPrintLikeAndroid(): void
    {
        $file = (new AndroidXmlFormatter())->parse(self::fixture('strings.xml'))->children;

        $this->assertSame('Total: 3.10', MessageFormatter::formatMessage('en', self::message($file['money']), [3.1]));
        $this->assertSame('Ann has 1234 new', MessageFormatter::formatMessage('en', self::message($file['unindexed']), ['Ann', 1234]));
        $this->assertSame('1 item', MessageFormatter::formatMessage('en', self::message($file['items_count']), ['items_count' => 1, 0 => 1]));
    }

    #[Test]
    public function aTranslationIsWrittenAsResources(): void
    {
        $written = (new AndroidXmlFormatter())->format(new FilePathContainer([
            'greeting' => "C'est {0} !",
            'files' => '{files, plural, one {{0, number, ::precision-integer group-off} fichier} other {{0, number, ::precision-integer group-off} fichiers}}',
            'menu' => new FilePathContainer([1 => 'Deux', 0 => 'Un']),
        ]));

        $this->assertStringContainsString('<string name="greeting">C\\\'est %1$s !</string>', $written);
        $this->assertStringContainsString('<item quantity="one">%1$d fichier</item>', $written);
        $this->assertStringContainsString("<string-array name=\"menu\">\n        <item>Un</item>\n        <item>Deux</item>", $written);
    }

    #[Test]
    public function aPluralInsideASentenceCoversTheWholeString(): void
    {
        $written = (new AndroidXmlFormatter())->format(new FilePathContainer([
            'left' => 'You have {0, plural, one {# file} other {# files}} in {1}.',
        ]));

        $this->assertStringContainsString('<item quantity="one">You have %1$d file in %2$s.</item>', $written);
        $this->assertStringContainsString('<item quantity="other">You have %1$d files in %2$s.</item>', $written);
    }

    #[Test]
    public function pluralsKeepEveryCategory(): void
    {
        $written = (new AndroidXmlFormatter())->format(new FilePathContainer([
            'n' => '{n, plural, zero {z} one {o} two {t} few {f} many {m} other {x}}',
        ]));

        foreach (['zero' => 'z', 'one' => 'o', 'two' => 't', 'few' => 'f', 'many' => 'm', 'other' => 'x'] as $quantity => $text) {
            $this->assertStringContainsString("<item quantity=\"{$quantity}\">{$text}</item>", $written);
        }
    }

    #[DataProvider('provideMessagesWithoutAnAndroidFormFailWithTheirNameCases')]
    #[Test]
    public function messagesWithoutAnAndroidFormFailWithTheirName(string $message): void
    {
        $this->expectException(AndroidResourceException::class);
        $this->expectExceptionMessage('"key"');

        (new AndroidXmlFormatter())->format(new FilePathContainer(['key' => $message]));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideMessagesWithoutAnAndroidFormFailWithTheirNameCases(): iterable
    {
        yield 'select' => ['{0, select, male {He} other {They}}'];

        yield 'two plurals' => ['{0, plural, other {# a}} {1, plural, other {# b}}'];

        yield 'exact number' => ['{0, plural, =0 {none} other {# items}}'];

        yield 'offset' => ['{0, plural, offset:1 other {# more}}'];

        yield 'hash of a named selector' => ['{count, plural, one {# item} other {# items}}'];

        yield 'named variable' => ['Hi {name}'];

        yield 'date' => ['{0, date, short}'];
    }

    #[Test]
    public function printfWithoutIcuFormFailsWithTheName(): void
    {
        $this->expectException(AndroidResourceException::class);
        $this->expectExceptionMessage('"hex"');

        (new AndroidXmlFormatter())->parse('<resources><string name="hex">Color %x</string></resources>');
    }

    #[DataProvider('provideArraysAreListsOfTextsCases')]
    #[Test]
    public function arraysAreListsOfTexts(FilePathContainer $file): void
    {
        $this->expectException(AndroidResourceException::class);
        $this->expectExceptionMessage('"a"');

        (new AndroidXmlFormatter())->format($file);
    }

    /**
     * @return iterable<string, array{FilePathContainer}>
     */
    public static function provideArraysAreListsOfTextsCases(): iterable
    {
        yield 'named items' => [new FilePathContainer(['a' => new FilePathContainer(['x' => 'X'])])];

        yield 'nested array' => [new FilePathContainer(['a' => new FilePathContainer([new FilePathContainer()])])];

        yield 'plural item' => [new FilePathContainer(['a' => new FilePathContainer(['{n, plural, other {x}}'])])];
    }

    #[Test]
    public function notAResourcesFileFails(): void
    {
        $this->expectException(AndroidResourceException::class);

        (new AndroidXmlFormatter())->parse('<html/>');
    }
}
