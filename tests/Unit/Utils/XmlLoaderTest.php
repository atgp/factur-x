<?php

namespace Atgp\FacturX\Tests\Unit\Utils;

use Atgp\FacturX\Utils\XmlLoader;
use PHPUnit\Framework\TestCase;

class XmlLoaderTest extends TestCase
{
    public function testLoadReturnsDocumentForWellFormedXml(): void
    {
        $document = XmlLoader::load('<root><child>value</child></root>');

        self::assertInstanceOf(\DOMDocument::class, $document);
        self::assertSame('root', $document->documentElement->nodeName);
    }

    /**
     * @dataProvider unloadableXmlProvider
     */
    public function testLoadReturnsNullForUnloadableXml(string $xml): void
    {
        self::assertNull(XmlLoader::load($xml));
    }

    /**
     * @return array<string, array{string}>
     */
    public function unloadableXmlProvider(): array
    {
        return [
            'empty' => [''],
            'whitespace only' => ["  \n "],
            'malformed' => ['<root><unclosed></root>'],
            'not xml' => ['not xml at all'],
        ];
    }

    public function testLoadRestoresLibxmlStateAndClearsErrors(): void
    {
        $previous = libxml_use_internal_errors(false);
        try {
            XmlLoader::load('<root><unclosed></root>');

            self::assertFalse(libxml_use_internal_errors());
            self::assertSame([], libxml_get_errors());
        } finally {
            libxml_use_internal_errors($previous);
        }
    }
}
