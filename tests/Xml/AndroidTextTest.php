<?php

declare(strict_types=1);

namespace Tests\Xml;

use DOMDocument;
use DOMElement;
use EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Xml\AndroidText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function assert;

/**
 * @internal
 */
final class AndroidTextTest extends TestCase
{
    private static function element(string $content): DOMElement
    {
        $document = new DOMDocument();
        $document->loadXML('<resources xmlns:xliff="' . AndroidText::XLIFF_NAMESPACE . '"><string>' . $content . '</string></resources>');
        $element = $document->getElementsByTagName('string')->item(0);
        assert($element instanceof DOMElement);

        return $element;
    }

    #[DataProvider('readings')]
    #[Test]
    public function androidTextIsRead(string $xml, string $text): void
    {
        $this->assertSame($text, AndroidText::read(self::element($xml)));
    }

    #[DataProvider('provideTextIsEscapedCases')]
    #[Test]
    public function textIsEscaped(string $text, string $escaped): void
    {
        $this->assertSame(str_replace('U', '\\u0020', $escaped), AndroidText::escape($text));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideTextIsEscapedCases(): iterable
    {
        yield 'apostrophe and quotes' => ["Don'" . 't "stop"', 'Don\\\'t \\"stop\\"'];

        yield 'controls' => ["a\\b\nc\td", 'a\\\\b\\nc\\td'];

        yield 'leading at' => ['@home', '\\@home'];

        yield 'leading question mark' => ['?x', '\\?x'];

        yield 'at in the middle' => ['me@home', 'me@home'];

        yield 'one trailing space' => ['a ', 'aU'];

        yield 'one leading space' => [' a', 'Ua'];

        yield 'spaces' => ['  a  b  ', 'UUa Ub U'];
    }

    #[Test]
    public function edgesAreEscapedOnlyAtTheEdges(): void
    {
        $this->assertSame('@x ', AndroidText::escape('@x ', false, false));
    }

    #[DataProvider('readings')]
    #[Test]
    public function writtenTextReadsTheSame(string $xml, string $text): void
    {
        $document = new DOMDocument();
        $element = $document->createElementNS(AndroidText::XLIFF_NAMESPACE, 'xliff:root');
        $document->appendChild($element);
        $string = $document->createElement('string');
        $element->appendChild($string);
        $string->appendChild(AndroidText::write($text, $document));

        $this->assertSame($text, AndroidText::read($string));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function readings(): iterable
    {
        yield 'escaped apostrophe and quotes' => ['Don\\\'t \\"stop\\"', "Don'" . 't "stop"'];

        yield 'backslash, new line, tab' => ['a\\\\b\\nc\\td', "a\\b\nc\td"];

        yield 'escaped at and question mark' => ['\\@home \\?', '@home ?'];

        yield 'unicode escape' => ['été', 'été'];

        yield 'whitespace collapses' => ["  one \n\t two  ", 'one two'];

        yield 'double quotes keep spaces' => ['"  two  spaces  "', '  two  spaces  '];

        yield 'quoted apostrophe' => ['"it' . "'" . 's"', "it's"];

        yield 'entities stay' => ['Tom &amp; Jerry &lt;3', 'Tom &amp; Jerry &lt;3'];

        yield 'markup stays' => ['Hi <b>%1$s</b> and <a href="https://x.y/?a=1&amp;b=2">link</a>', 'Hi <b>%1$s</b> and <a href="https://x.y/?a=1&amp;b=2">link</a>'];

        yield 'escapes inside markup' => ['<i>Don\\\'t</i>', "<i>Don't</i>"];

        yield 'empty element' => ['a<br/>b', 'a<br/>b'];

        yield 'cdata' => ['<![CDATA[<b>x</b>]]>', '<![CDATA[<b>x</b>]]>'];

        yield 'comment is dropped' => ['a<!-- note -->b', 'ab'];

        yield 'xliff' => ['Hi <xliff:g id="n">%1$s</xliff:g>', 'Hi <xliff:g id="n">%1$s</xliff:g>'];

        yield 'trailing backslash' => ['a\\', 'a\\'];

        yield 'short unicode escape is a letter' => ['\\u12', 'u12'];
    }

    #[Test]
    public function brokenMarkupIsWrittenAsText(): void
    {
        $document = new DOMDocument();
        $string = $document->createElement('string');
        $document->appendChild($string);
        $string->appendChild(AndroidText::write('Hello <b>world', $document));

        $this->assertSame('<string>Hello &lt;b&gt;world</string>', $document->saveXML($string));
    }
}
