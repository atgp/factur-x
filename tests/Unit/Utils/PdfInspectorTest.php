<?php

namespace Atgp\FacturX\Tests\Unit\Utils;

use Atgp\FacturX\Utils\Exception\PdfParsingException;
use Atgp\FacturX\Utils\PdfInspector;
use PHPUnit\Framework\TestCase;

class PdfInspectorTest extends TestCase
{
    public function testConstructorThrowsForGarbageBinary(): void
    {
        $this->expectException(PdfParsingException::class);
        $this->expectExceptionMessage('Unable to parse PDF');
        new PdfInspector('this is not a pdf at all %%%');
    }

    public function testBlankPdfHasNoXmpAndNoEmbeddedFile(): void
    {
        $pdf = new \setasign\Fpdi\Fpdi();
        $pdf->AddPage();

        $inspector = new PdfInspector($pdf->Output('S'));

        self::assertNull($inspector->getXmpMetadata());
        self::assertNull($inspector->getEmbeddedFile(['factur-x.xml']));
    }

    /**
     * Same PDF files as the Reader: Smalot loses the Filespec of the first one, found by the second attempt.
     *
     * @dataProvider \Atgp\FacturX\Tests\Unit\ReaderTest::objectStreamPdfProvider
     */
    public function testGetEmbeddedFileFromObjectStream(string $fixturePath): void
    {
        $expectedXml = (string) file_get_contents(__DIR__.'/../../fixtures/xml/facturx-minimum.xml');

        $file = (new PdfInspector((string) file_get_contents($fixturePath)))->getEmbeddedFile(['factur-x.xml']);

        self::assertNotNull($file);
        self::assertSame('factur-x.xml', $file->getFilename());
        self::assertSame($expectedXml, $file->getContent());
    }

    /**
     * Neither the parser of Smalot nor the second attempt find a Filespec with an allowed filename.
     */
    public function testGetEmbeddedFileReturnsNullForOtherFilenameInObjectStream(): void
    {
        $pdfContent = (string) file_get_contents(__DIR__.'/../../fixtures/pdf/facturx-objstm-leading-whitespace.pdf');
        $inspector = new PdfInspector($pdfContent);

        self::assertNull($inspector->getEmbeddedFile(['other.xml']));
        // A miss does not prevent a later hit
        self::assertNotNull($inspector->getEmbeddedFile(['factur-x.xml']));
    }
}
