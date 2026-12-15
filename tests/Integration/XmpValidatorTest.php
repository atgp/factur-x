<?php

namespace Atgp\FacturX\Tests\Integration;

use Atgp\FacturX\Exceptions\XmpValidator\InvalidPdfException;
use Atgp\FacturX\Exceptions\XmpValidator\XmpValidationFailureException;
use Atgp\FacturX\Reader;
use Atgp\FacturX\Writer;
use Atgp\FacturX\XmpValidator;
use PHPUnit\Framework\TestCase;

class XmpValidatorTest extends TestCase
{
    private static string $blankPdf;
    private static string $facturxPdf;

    public static function setUpBeforeClass(): void
    {
        $pdf = new \setasign\Fpdi\Fpdi();
        $pdf->AddPage();
        self::$blankPdf = $pdf->Output('S');

        $xml = (string) file_get_contents(__DIR__.'/../fixtures/xml/facturx-minimum.xml');
        self::$facturxPdf = (new Writer())->generate(self::$blankPdf, $xml);
    }

    /**
     * @dataProvider \Atgp\FacturX\Tests\Integration\WriterReaderTest::facturxProfileProvider
     */
    public function testWriterOutputHasValidXmp(string $fixturePath): void
    {
        $pdf = (new Writer())->generate(self::$blankPdf, (string) file_get_contents($fixturePath));
        $validator = new XmpValidator();

        self::assertTrue($validator->validate($pdf), implode(\PHP_EOL, array_map('strval', $validator->getErrors())));
        self::assertSame([], $validator->getWarnings(), implode(\PHP_EOL, array_map('strval', $validator->getWarnings())));
    }

    public function testValidatorReportsTamperedXmp(): void
    {
        $validator = new XmpValidator();

        self::assertFalse($validator->validate(self::tamperDocumentType(self::$facturxPdf)));
        self::assertCount(1, $validator->getErrors());
        self::assertSame('BR-HYBRID-06', $validator->getErrors()[0]->getRule());
    }

    public function testValidatorIgnoresXmpOfPreviousRevision(): void
    {
        // New revision (incremental update) whose catalog no longer references any XMP metadata
        $pdf = PdfTamperer::appendIncrementalUpdate(
            self::$facturxPdf,
            static fn (string $catalog): string => (string) preg_replace('#/Metadata \d+ 0 R\n#', '', $catalog)
        );
        $validator = new XmpValidator();

        self::assertFalse($validator->validate($pdf));
        self::assertSame(['[BR-HYBRID-03] XMP metadata not found in PDF catalog.'], array_map('strval', $validator->getErrors()));
    }

    public function testValidatorReportsUnreadableEmbeddedFile(): void
    {
        $validator = new XmpValidator();

        self::assertFalse($validator->validate(PdfTamperer::breakEmbeddedFileReference(self::$facturxPdf)));
        self::assertSame(["[BR-HYBRID-13] Embedded file 'factur-x.xml' is not readable."], array_map('strval', $validator->getErrors()));
        self::assertSame([], $validator->getWarnings());
    }

    public function testValidatorReportsUnresolvableEmbeddedFileDictionaryAsInvalidPdf(): void
    {
        $this->expectException(InvalidPdfException::class);
        $this->expectExceptionMessage('Unable to get embedded file from PDF');
        (new XmpValidator())->validate(PdfTamperer::breakEmbeddedFileDictionary(self::$facturxPdf));
    }

    public function testLegacyVersionIsOnlyAWarning(): void
    {
        $pdf = PdfTamperer::replace(self::$facturxPdf, '<fx:Version>1.0</fx:Version>', '<fx:Version>2p0</fx:Version>');
        $validator = new XmpValidator();

        self::assertTrue($validator->validate($pdf));
        self::assertCount(1, $validator->getWarnings());
        self::assertSame('BR-HYBRID-10', $validator->getWarnings()[0]->getRule());
        // Warnings do not make the validation fail
        $validator->validateWithException($pdf);
    }

    public function testValidateWithExceptionThrowsOnTamperedXmp(): void
    {
        $this->expectException(XmpValidationFailureException::class);
        $this->expectExceptionMessage('[BR-HYBRID-06]');
        (new XmpValidator())->validateWithException(self::tamperDocumentType(self::$facturxPdf));
    }

    public function testReaderValidatesXmpWhenRequested(): void
    {
        $xml = (new Reader())->extractXML(self::$facturxPdf, true, Reader::ALLOWED_FILENAMES, true);

        self::assertStringContainsString('urn:factur-x.eu:1p0:minimum', $xml);
    }

    public function testReaderThrowsOnInvalidXmpWhenRequested(): void
    {
        $this->expectException(XmpValidationFailureException::class);
        $this->expectExceptionMessage('[BR-HYBRID-06]');
        (new Reader())->extractXML(self::tamperDocumentType(self::$facturxPdf), true, Reader::ALLOWED_FILENAMES, true);
    }

    public function testReaderDoesNotFailOnXmpWarnings(): void
    {
        $pdf = PdfTamperer::replace(self::$facturxPdf, '<fx:Version>1.0</fx:Version>', '<fx:Version>2p0</fx:Version>');

        $xml = (new Reader())->extractXML($pdf, true, Reader::ALLOWED_FILENAMES, true);

        self::assertStringContainsString('urn:factur-x.eu:1p0:minimum', $xml);
    }

    public function testReaderIgnoresXmpByDefault(): void
    {
        $xml = (new Reader())->extractXML(self::tamperDocumentType(self::$facturxPdf));

        self::assertStringContainsString('urn:factur-x.eu:1p0:minimum', $xml);
    }

    /**
     * Replaces fx:DocumentType by a same-length invalid value, keeping PDF offsets intact.
     */
    private static function tamperDocumentType(string $pdf): string
    {
        return PdfTamperer::replace(
            $pdf,
            '<fx:DocumentType>INVOICE</fx:DocumentType>',
            '<fx:DocumentType>INVOIXE</fx:DocumentType>'
        );
    }
}
