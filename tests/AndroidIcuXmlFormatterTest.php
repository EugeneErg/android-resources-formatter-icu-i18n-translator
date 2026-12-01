<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\AndroidIcuXmlFormatter;
use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Exceptions\AndroidResourceException;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class AndroidIcuXmlFormatterTest extends TestCase
{
    private const FILE = <<<'XML'
        <?xml version="1.0" encoding="utf-8"?>
        <resources>
            <string name="files">{count, plural, one {Don\'t lose # file} other {Don\'t lose # files}}</string>
            <string name="hidden" translatable="false">{x}</string>
            <plurals name="legacy">
                <item quantity="one">One {thing}</item>
                <item quantity="other">Many</item>
            </plurals>
            <string-array name="days">
                <item>Mon</item>
            </string-array>
        </resources>

        XML;

    #[Test]
    public function stringsAreIcuMessages(): void
    {
        $file = (new AndroidIcuXmlFormatter())->parse(self::FILE);

        $this->assertSame("{count, plural, one {Don't lose # file} other {Don't lose # files}}", $file->children['files'] ?? null);
        $this->assertArrayNotHasKey('hidden', $file->children);
        $legacy = $file->children['legacy'] ?? null;
        $this->assertNotInstanceOf(FilePathContainer::class, $legacy);
        $this->assertSame('{legacy, plural, one {One {thing}} other {Many}}', (string) $legacy);
        $this->assertEquals(new FilePathContainer(['Mon']), $file->children['days'] ?? null);
    }

    #[Test]
    public function everyMessageIsWrittenAsAString(): void
    {
        $formatter = new AndroidIcuXmlFormatter();

        $this->assertSame(<<<'XML'
            <?xml version="1.0" encoding="utf-8"?>
            <resources>
                <string name="files">{count, plural, one {Don\'t lose # file} other {Don\'t lose # files}}</string>
                <string name="legacy">{legacy, plural, one {One {thing}} other {Many}}</string>
                <string name="percent" formatted="false">{0} is 50%</string>
                <string-array name="days">
                    <item>Tue</item>
                    <item>Mon</item>
                </string-array>
            </resources>

            XML, $formatter->format(new FilePathContainer([
            'files' => "{count, plural, one {Don't lose # file} other {Don't lose # files}}",
            'legacy' => $formatter->parse(self::FILE)->children['legacy'] ?? '',
            'percent' => '{0} is 50%',
            'days' => new FilePathContainer([1 => 'Mon', 0 => 'Tue']),
        ])));
    }

    #[Test]
    public function arraysAreListsOfTexts(): void
    {
        $this->expectException(AndroidResourceException::class);
        $this->expectExceptionMessage('"days": a string-array has items 0, 1, 2…');

        (new AndroidIcuXmlFormatter())->format(new FilePathContainer(['days' => new FilePathContainer(['x' => 'X'])]));
    }

    #[Test]
    public function arraysHaveNoNestedArrays(): void
    {
        $this->expectException(AndroidResourceException::class);
        $this->expectExceptionMessage('"days": a string-array cannot contain another array.');

        (new AndroidIcuXmlFormatter())->format(new FilePathContainer(['days' => new FilePathContainer([new FilePathContainer()])]));
    }
}
