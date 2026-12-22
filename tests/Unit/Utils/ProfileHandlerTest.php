<?php

namespace Atgp\FacturX\Tests\Unit\Utils;

use Atgp\FacturX\Utils\Exception\ProfileResolutionException;
use Atgp\FacturX\Utils\ProfileHandler;
use Atgp\FacturX\Writer;
use PHPUnit\Framework\TestCase;

class ProfileHandlerTest extends TestCase
{
    /**
     * @dataProvider validProfileProvider
     */
    public function testGetReturnsProfileFromValidXml(string $urn, string $expectedProfile): void
    {
        $document = $this->createFacturXDocument($urn);

        self::assertSame($expectedProfile, ProfileHandler::get($document));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public function validProfileProvider(): array
    {
        return [
            'minimum' => ['urn:factur-x.eu:1p0:minimum', 'minimum'],
            'basicwl' => ['urn:factur-x.eu:1p0:basicwl', 'basicwl'],
            'basic' => ['urn:factur-x.eu:1p0:basic', 'basic'],
            'en16931' => ['urn:cen.eu:en16931:2017', 'en16931'],
            'extended' => ['urn:factur-x.eu:1p0:extended', 'extended'],
            'second-to-last segment' => ['urn:factur-x.eu:1p0:extended:comfort', 'extended'],
        ];
    }

    public function testGetReturnsProfileWithAliasedNamespaces(): void
    {
        // Real-world emitters use arbitrary namespace prefixes (ns1, ns2, ...)
        // and a default namespace for CrossIndustryInvoice instead of rsm/ram.
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<CrossIndustryInvoice '
            .'xmlns="urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100">'
            .'<ns1:ExchangedDocumentContext '
            .'xmlns:ns1="urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100">'
            .'<ns2:GuidelineSpecifiedDocumentContextParameter '
            .'xmlns:ns2="urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100">'
            .'<ns2:ID>urn:cen.eu:en16931:2017</ns2:ID>'
            .'</ns2:GuidelineSpecifiedDocumentContextParameter>'
            .'</ns1:ExchangedDocumentContext>'
            .'</CrossIndustryInvoice>';

        $document = new \DOMDocument();
        $document->loadXML($xml);

        self::assertSame('en16931', ProfileHandler::get($document));
    }

    public function testGetThrowsExceptionForMissingId(): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<rsm:CrossIndustryInvoice '
            .'xmlns:rsm="urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100" '
            .'xmlns:ram="urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100">'
            .'<rsm:ExchangedDocumentContext/>'
            .'</rsm:CrossIndustryInvoice>';

        $document = new \DOMDocument();
        $document->loadXML($xml);

        $this->expectException(ProfileResolutionException::class);
        ProfileHandler::get($document);
    }

    public function testGetThrowsExceptionForInvalidProfile(): void
    {
        $document = $this->createFacturXDocument('urn:factur-x.eu:1p0:nonexistent');

        $this->expectException(ProfileResolutionException::class);
        $this->expectExceptionMessage('Invalid Factur-X URN');
        ProfileHandler::get($document);
    }

    public function testGetThrowsExceptionForIdWithoutColon(): void
    {
        $document = $this->createFacturXDocument('foo');

        $this->expectException(ProfileResolutionException::class);
        $this->expectExceptionMessage('Invalid Factur-X URN : foo');
        ProfileHandler::get($document);
    }

    /**
     * @dataProvider allProfilesProvider
     */
    public function testHasReturnsTrueForAllValidProfiles(string $profile): void
    {
        self::assertTrue(ProfileHandler::has($profile));
    }

    /**
     * @return array<string, array{string}>
     */
    public function allProfilesProvider(): array
    {
        return [
            'minimum' => ['minimum'],
            'basicwl' => ['basicwl'],
            'basic' => ['basic'],
            'en16931' => ['en16931'],
            'extended' => ['extended'],
            'zugferd' => ['zugferd'],
        ];
    }

    public function testHasReturnsFalseForInvalidProfile(): void
    {
        self::assertFalse(ProfileHandler::has('invalid'));
    }

    public function testXmpConformanceLevelsCoverFacturxProfiles(): void
    {
        self::assertSame([
            'minimum' => 'MINIMUM',
            'basicwl' => 'BASIC WL',
            'basic' => 'BASIC',
            'en16931' => 'EN 16931',
            'extended' => 'EXTENDED',
        ], ProfileHandler::XMP_CONFORMANCE_LEVELS);
    }

    public function testWriterXmpConformanceLevelsIsAliasOfProfileHandler(): void
    {
        self::assertSame(ProfileHandler::XMP_CONFORMANCE_LEVELS, Writer::XMP_CONFORMANCE_LEVELS);
    }

    private function createFacturXDocument(string $urn): \DOMDocument
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<rsm:CrossIndustryInvoice '
            .'xmlns:rsm="urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100" '
            .'xmlns:ram="urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100">'
            .'<rsm:ExchangedDocumentContext>'
            .'<ram:GuidelineSpecifiedDocumentContextParameter>'
            .'<ram:ID>'.$urn.'</ram:ID>'
            .'</ram:GuidelineSpecifiedDocumentContextParameter>'
            .'</rsm:ExchangedDocumentContext>'
            .'</rsm:CrossIndustryInvoice>';

        $document = new \DOMDocument();
        $document->loadXML($xml);

        return $document;
    }
}
