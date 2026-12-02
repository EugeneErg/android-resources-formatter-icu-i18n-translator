<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\AndroidIcuXmlFormatter;
use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\AndroidXmlFormatter;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Markup of strings survives translation: providers see the words, <xliff:g> is not translated.
 *
 * @internal
 */
final class MarkupTest extends TestCase
{
    private const DICTIONARY = ['Hello ' => 'Привет ', '!' => '!', 'Welcome, ' => 'Добро пожаловать, ', 'Tom & Jerry' => 'Том и Джерри', 'Bob' => 'Боб'];

    private static function resources(string $strings): string
    {
        return '<?xml version="1.0" encoding="utf-8"?>' . "\n"
            . '<resources xmlns:xliff="urn:oasis:names:tc:xliff:document:1.2">' . "\n" . $strings . "</resources>\n";
    }

    #[Test]
    public function tagsAndCodesNeverReachAProvider(): void
    {
        $memory = new InMemoryTranslator(['android' => new AndroidXmlFormatter()], self::DICTIONARY);
        $memory->translator->addFile('android', 'strings', self::resources(
            '    <string name="bold">Hello <b>%1$s</b>!</string>' . "\n"
            . '    <string name="welcome">Welcome, <xliff:g id="name" example="Bob">%1$s</xliff:g>!</string>' . "\n"
            . '    <string name="tom">Tom &amp; Jerry</string>' . "\n",
        ), 'en');

        $this->assertSame(
            self::resources(
                '    <string name="bold">Привет <b>%1$s</b>!</string>' . "\n"
                . '    <string name="welcome">Добро пожаловать, <xliff:g id="name" example="Bob">%1$s</xliff:g>!</string>' . "\n"
                . '    <string name="tom">Том и Джерри</string>' . "\n",
            ),
            $memory->translator->getFile('android', 'strings', 'ru'),
        );
        $this->assertSame(['Hello {0}{1}{2}!', 'Welcome, {0}!', 'Tom & Jerry'], $memory->machine->requests, 'the example "Bob" is not translated');
    }

    #[Test]
    public function aTranslationWithOtherMarkupIsNotImported(): void
    {
        $memory = new InMemoryTranslator(['android' => new AndroidIcuXmlFormatter()]);
        $memory->translator->addFile('android', 'strings', self::resources('    <string name="bold">Hello <b>{name}</b>!</string>' . "\n"), 'en');

        $result = $memory->translator->importTranslations('android', 'strings', self::resources('    <string name="bold">Привет <i>{name}</i>!</string>' . "\n"), 'ru');

        $this->assertSame([], $result->imported);
        $this->assertSame(['bold' => 'the markup of the translation differs from the message: expected [</b>, <b>], got [</i>, <i>]'], $result->skipped);
    }
}
