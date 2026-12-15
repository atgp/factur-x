<?php

namespace Atgp\FacturX\Tests\Unit\Xmp;

use Atgp\FacturX\Exceptions\XmpValidator\InvalidXmpException;
use Atgp\FacturX\Xmp\FacturxXmpExtractor;
use Atgp\FacturX\Xmp\FacturxXmpProperties;
use PHPUnit\Framework\TestCase;

class FacturxXmpExtractorTest extends TestCase
{
    public function testExtractReadsElementForm(): void
    {
        $properties = (new FacturxXmpExtractor())->extract(XmpFixtureBuilder::build());

        self::assertDefaultProperties($properties, 'fx', FacturxXmpExtractor::NAMESPACE_URI);
    }

    public function testExtractReadsAttributeForm(): void
    {
        $xmp = XmpFixtureBuilder::build([], 'fx', FacturxXmpExtractor::NAMESPACE_URI, true);

        $properties = (new FacturxXmpExtractor())->extract($xmp);

        self::assertDefaultProperties($properties, 'fx', FacturxXmpExtractor::NAMESPACE_URI);
    }

    public function testExtractFindsExactNamespaceUriWithAnotherPrefix(): void
    {
        $properties = (new FacturxXmpExtractor())->extract(XmpFixtureBuilder::build([], 'facturx'));

        self::assertDefaultProperties($properties, 'facturx', FacturxXmpExtractor::NAMESPACE_URI);
    }

    /**
     * @dataProvider wrongNamespaceUriProvider
     */
    public function testExtractFindsFxPrefixBoundToWrongNamespaceUri(string $namespaceUri): void
    {
        $properties = (new FacturxXmpExtractor())->extract(XmpFixtureBuilder::build([], 'fx', $namespaceUri));

        self::assertDefaultProperties($properties, 'fx', $namespaceUri);
    }

    /**
     * @return array<string, array{string}>
     */
    public function wrongNamespaceUriProvider(): array
    {
        return [
            'missing trailing #' => ['urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0'],
            'lowercase' => ['urn:factur-x:pdfa:crossindustrydocument:invoice:1p0#'],
        ];
    }

    public function testExtractReturnsNullWithoutFacturxProperties(): void
    {
        self::assertNull((new FacturxXmpExtractor())->extract(XmpFixtureBuilder::buildWithoutFacturx()));
    }

    /**
     * @dataProvider legacyZugferdNamespaceUriProvider
     */
    public function testExtractReturnsNullForLegacyZugferdXmp(string $namespaceUri): void
    {
        $xmp = XmpFixtureBuilder::build(['ConformanceLevel' => 'BASIC'], 'zf', $namespaceUri);

        self::assertNull((new FacturxXmpExtractor())->extract($xmp));
    }

    public function testExtractReturnsNullForMissingProperty(): void
    {
        $properties = (new FacturxXmpExtractor())->extract(XmpFixtureBuilder::build(['Version' => null]));

        self::assertNotNull($properties);
        self::assertNull($properties->getVersion());
        self::assertSame('INVOICE', $properties->getDocumentType());
    }

    public function testExtractTrimsValues(): void
    {
        $properties = (new FacturxXmpExtractor())->extract(XmpFixtureBuilder::build(['ConformanceLevel' => "  EN 16931 \n"]));

        self::assertNotNull($properties);
        self::assertSame('EN 16931', $properties->getConformanceLevel());
    }

    public function testExtractPrefersElementOverAttribute(): void
    {
        $xmp = str_replace(
            '<rdf:Description rdf:about=""',
            '<rdf:Description rdf:about="" fx:Version="9.9"',
            XmpFixtureBuilder::build()
        );

        $properties = (new FacturxXmpExtractor())->extract($xmp);

        self::assertNotNull($properties);
        self::assertSame('1.0', $properties->getVersion());
    }

    /**
     * @dataProvider propertiesOutsideRdfDescriptionProvider
     */
    public function testExtractIgnoresPropertiesOutsideRdfDescription(string $rdfContent): void
    {
        $xmp = '<x:xmpmeta xmlns:x="adobe:ns:meta/">'
            .'<rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#" xmlns:fx="'.FacturxXmpExtractor::NAMESPACE_URI.'">'
            .$rdfContent
            .'</rdf:RDF>'
            .'</x:xmpmeta>';

        self::assertNull((new FacturxXmpExtractor())->extract($xmp));
    }

    /**
     * @return array<string, array{string}>
     */
    public function propertiesOutsideRdfDescriptionProvider(): array
    {
        $properties = '<fx:DocumentType>INVOICE</fx:DocumentType><fx:DocumentFileName>factur-x.xml</fx:DocumentFileName>'
            .'<fx:Version>1.0</fx:Version><fx:ConformanceLevel>MINIMUM</fx:ConformanceLevel>';

        return [
            'directly under rdf:RDF' => [$properties],
            'fields of another property' => [
                '<rdf:Description rdf:about="" xmlns:ex="http://example.com/ns#">'
                .'<ex:Invoice rdf:parseType="Resource">'.$properties.'</ex:Invoice>'
                .'</rdf:Description>',
            ],
        ];
    }

    /**
     * @dataProvider malformedXmpProvider
     */
    public function testExtractThrowsForMalformedXmp(string $xmp): void
    {
        $this->expectException(InvalidXmpException::class);
        $this->expectExceptionMessage('XMP metadata is not well-formed XML.');
        (new FacturxXmpExtractor())->extract($xmp);
    }

    /**
     * @return array<string, array{string}>
     */
    public function malformedXmpProvider(): array
    {
        return [
            'empty' => [''],
            'truncated' => ['<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF'],
        ];
    }

    /**
     * @dataProvider legacyZugferdNamespaceUriProvider
     */
    public function testIsLegacyZugferd(string $namespaceUri): void
    {
        $extractor = new FacturxXmpExtractor();
        $zugferdXmp = XmpFixtureBuilder::build(['ConformanceLevel' => 'BASIC'], 'zf', $namespaceUri);

        self::assertTrue($extractor->isLegacyZugferd($zugferdXmp));
        self::assertFalse($extractor->isLegacyZugferd(XmpFixtureBuilder::build()));
    }

    /**
     * @return array<string, array{string}>
     */
    public function legacyZugferdNamespaceUriProvider(): array
    {
        return [
            'ZUGFeRD 1.0' => [FacturxXmpExtractor::ZUGFERD1_NAMESPACE_URI],
            'ZUGFeRD 2.0' => [FacturxXmpExtractor::ZUGFERD2_NAMESPACE_URI],
        ];
    }

    private static function assertDefaultProperties(?FacturxXmpProperties $properties, string $prefix, string $namespaceUri): void
    {
        self::assertNotNull($properties);
        self::assertSame($prefix, $properties->getPrefix());
        self::assertSame($namespaceUri, $properties->getNamespaceUri());
        self::assertSame('INVOICE', $properties->getDocumentType());
        self::assertSame('factur-x.xml', $properties->getDocumentFileName());
        self::assertSame('1.0', $properties->getVersion());
        self::assertSame('MINIMUM', $properties->getConformanceLevel());
    }
}
