<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\AndroidIcuXmlFormatter;
use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\AndroidXmlFormatter;
use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Exceptions\AndroidResourceException;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Message;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use EugeneErg\ICUMessageFormatParser\Parser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Writing into a strings.xml as it is: what the translator does not store stays.
 *
 * @internal
 */
final class FormatOverTest extends TestCase
{
    private const HEAD = '<?xml version="1.0" encoding="utf-8"?>' . "\n";

    /**
     * @param array<string, string> $messages
     */
    private static function file(array $messages): TranslationFile
    {
        return TranslationFile::single('en', new FilePathContainer(array_map(static fn (string $message): Message => new Message((new Parser())->parse($message)), $messages)));
    }

    #[Test]
    public function commentsAttributesAndOtherResourcesStay(): void
    {
        $russian = $this->fixture('strings.ru.xml');
        $memory = new InMemoryTranslator(['android' => new AndroidXmlFormatter()], ['Hello ' => 'Привет ', '!' => '!', 'Mon' => 'Пн', "Tue's" => 'Вт', '50% off' => 'Скидка 50%']);
        $memory->translator->addFile('android', 'strings', $this->fixture('strings.xml'), 'en');
        $memory->translator->importTranslations('android', 'strings', $russian, 'ru');

        // unchanged texts keep their form ("%s: %d"), new ones come in the order of the source,
        // "removed" is gone from the source, the dimen and the comments stay
        $this->assertSame($this->fixture('strings.ru.updated.xml'), $memory->translator->updateFile('android', 'strings', $russian, 'ru'));
    }

    #[Test]
    public function aChangedTextKeepsItsElementAndAttributes(): void
    {
        $base = self::HEAD . "<resources xmlns:tools=\"http://schemas.android.com/tools\">\n    <string name=\"a\" tools:ignore=\"Typos\" formatted=\"false\">Old</string>\n</resources>\n";

        $this->assertSame(
            self::HEAD . "<resources xmlns:tools=\"http://schemas.android.com/tools\">\n    <string name=\"a\" tools:ignore=\"Typos\">New</string>\n</resources>\n",
            (new AndroidXmlFormatter())->formatOver(self::file(['a' => 'New']), $base),
        );
    }

    /**
     * Android shows the value of an entity, so it is in the text; where a text is not changed, the reference stays.
     */
    #[Test]
    public function entitiesOfTheFileAreReadAsTheirValues(): void
    {
        $base = "<?xml version=\"1.0\" encoding=\"utf-8\"?>\n<!DOCTYPE resources [\n<!ENTITY app \"Acme\">\n<!ENTITY pro \"<b>&app;</b> Pro\">\n]>\n"
            . "<resources>\n    <string name=\"a\">Welcome to &app;!</string>\n    <string name=\"b\">Try &pro; now</string>\n</resources>\n";
        $formatter = new AndroidXmlFormatter();
        $messages = array_map(static fn (FilePathContainer|Message $message): string => $message instanceof Message ? (string) $message->types : '', $formatter->parse($base, 'en')->first()->children);

        $this->assertSame(['a' => 'Welcome to Acme!', 'b' => 'Try <b>Acme</b> Pro now'], $messages);
        $this->assertSame($base, $formatter->formatOver(self::file($messages), $base));
        $this->assertSame(
            str_replace('Welcome to &app;!', 'Hi, Acme!', $base),
            $formatter->formatOver(self::file(['a' => 'Hi, Acme!'] + $messages), $base),
        );
    }

    #[Test]
    public function anEntityWithoutATextInTheFileIsRefused(): void
    {
        $this->expectException(AndroidResourceException::class);
        $this->expectExceptionMessage('&app; has no text in this file.');

        (new AndroidXmlFormatter())->parse('<!DOCTYPE resources [<!ENTITY app SYSTEM "app.txt">]><resources><string name="a">&app;</string></resources>', 'en');
    }

    /**
     * aapt collapses spaces, and U+00A0 is not one; control characters and a carriage return are written as `\\u000d`.
     */
    #[Test]
    public function charactersXmlLosesStay(): void
    {
        $formatter = new AndroidXmlFormatter();
        $text = "a\r\nb\x01 <b>c\x1F</b> d\u{A0}\u{A0}";
        $written = $formatter->format(self::file(['a' => $text]));

        $this->assertStringContainsString('a\\u000d\\nb\\u0001 <b>c\\u001f</b> d', $written);
        $child = $formatter->parse($written, 'en')->first()->children['a'];
        $this->assertInstanceOf(Message::class, $child);
        $this->assertSame($text, (string) $child->types);
    }

    #[Test]
    public function aResourceOfAnotherKindIsReplaced(): void
    {
        $base = self::HEAD . "<resources>\n    <string name=\"n\">%d files</string>\n</resources>\n";

        $this->assertSame(
            self::HEAD . "<resources>\n    <plurals name=\"n\">\n        <item quantity=\"one\">%1\$d file</item>\n        <item quantity=\"other\">%1\$d files</item>\n    </plurals>\n</resources>\n",
            (new AndroidXmlFormatter())->formatOver(self::file(['n' => '{0, plural, one {{0, number, ::precision-integer group-off} file} other {{0, number, ::precision-integer group-off} files}}']), $base),
        );
    }

    #[Test]
    public function aResourceItCannotReadIsWrittenAnew(): void
    {
        $base = self::HEAD . "<resources>\n    <string name=\"a\">%5d</string>\n</resources>\n";

        $this->assertStringContainsString('<string name="a">Fixed</string>', (new AndroidXmlFormatter())->formatOver(self::file(['a' => 'Fixed']), $base));
    }

    #[Test]
    public function anUnchangedArrayAndAnUnreadableText(): void
    {
        $base = self::HEAD . "<resources>\n    <string-array name=\"d\">\n      <item>Mo</item>\n    </string-array>\n    <string name=\"b\">{broken</string>\n</resources>\n";
        $file = TranslationFile::single('en', new FilePathContainer(['d' => new FilePathContainer([new Message((new Parser())->parse('Mo'))]), 'b' => new Message((new Parser())->parse('Fixed'))]));
        $expected = str_replace('{broken', 'Fixed', $base);

        $this->assertSame($expected, (new AndroidIcuXmlFormatter())->formatOver($file, $base));
        $this->assertSame($expected, (new AndroidXmlFormatter())->formatOver($file, str_replace('{broken', '%5d', $base)));
    }

    #[Test]
    public function newResourcesBeforeTheFirstOneAndInAnEmptyFile(): void
    {
        $file = self::file(['a' => 'A', 'b' => 'B']);

        $this->assertSame(
            self::HEAD . "<resources>\n    <string name=\"a\">A</string>\n    <string name=\"b\">B</string>\n</resources>\n",
            (new AndroidXmlFormatter())->formatOver($file, self::HEAD . "<resources>\n    <string name=\"b\">B</string>\n</resources>\n"),
        );
        $this->assertSame(
            self::HEAD . "<resources>\n    <string name=\"a\">A</string>\n    <string name=\"b\">B</string>\n</resources>\n",
            (new AndroidXmlFormatter())->formatOver($file, self::HEAD . '<resources/>'),
        );
    }

    #[Test]
    public function icuResourcesAreUpdatedToo(): void
    {
        $base = self::HEAD . "<resources>\n    <!-- kept -->\n    <string name=\"a\">{n, plural, one {# file} other {# files}}</string>\n    <string-array name=\"days\">\n        <item>Mo</item>\n    </string-array>\n</resources>\n";
        $file = TranslationFile::single('en', new FilePathContainer([
            'a' => new Message((new Parser())->parse('{n, plural, one {# file} other {# files}}')),
            'days' => new FilePathContainer([new Message((new Parser())->parse('Mon'))]),
        ]));

        $this->assertSame(
            str_replace('<item>Mo</item>', '<item>Mon</item>', $base),
            (new AndroidIcuXmlFormatter())->formatOver($file, $base),
        );
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/fixtures/' . $name);
    }
}
