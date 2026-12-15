<?php

namespace Atgp\FacturX\Tests\Integration;

use Atgp\FacturX\Reader;
use Atgp\FacturX\Utils\PdfInspector;
use Atgp\FacturX\Writer;
use PHPUnit\Framework\TestCase;

class PdfInspectorTest extends TestCase
{
    private static string $facturxPdf;

    public static function setUpBeforeClass(): void
    {
        $blank = new \setasign\Fpdi\Fpdi();
        $blank->AddPage();
        $xml = (string) file_get_contents(__DIR__.'/../fixtures/xml/facturx-minimum.xml');

        self::$facturxPdf = (new Writer())->generate($blank->Output('S'), $xml, null, false, [
            ['path' => '<extra/>', 'name' => 'extra.xml', 'desc' => 'Extra XML'],
        ]);
    }

    public function testGetXmpMetadataReturnsCatalogMetadataStream(): void
    {
        $xmp = (new PdfInspector(self::$facturxPdf))->getXmpMetadata();

        self::assertIsString($xmp);
        self::assertStringContainsString('urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0#', $xmp);
        self::assertStringContainsString('<fx:ConformanceLevel>MINIMUM</fx:ConformanceLevel>', $xmp);
    }

    public function testGetXmpMetadataReadsCurrentRevisionOfIncrementallyUpdatedPdf(): void
    {
        $xmp = (string) (new PdfInspector(self::$facturxPdf))->getXmpMetadata();
        $newXmp = str_replace('<fx:ConformanceLevel>MINIMUM</fx:ConformanceLevel>', '<fx:ConformanceLevel>EXTENDED</fx:ConformanceLevel>', $xmp);
        $pdf = PdfTamperer::appendIncrementalUpdate(
            self::$facturxPdf,
            static fn (string $catalog, array $extraNumbers): string => (string) preg_replace('#/Metadata \d+ 0 R#', sprintf('/Metadata %d 0 R', $extraNumbers[0]), $catalog),
            [sprintf("<<\n/Type /Metadata\n/Subtype /XML\n/Length %d\n>>\nstream\n%s\nendstream", strlen($newXmp), $newXmp)]
        );

        self::assertStringContainsString('<fx:ConformanceLevel>EXTENDED</fx:ConformanceLevel>', (string) (new PdfInspector($pdf))->getXmpMetadata());
    }

    public function testGetXmpMetadataIgnoresPreviousRevisionWhenCurrentCatalogHasNoMetadata(): void
    {
        $pdf = PdfTamperer::appendIncrementalUpdate(
            self::$facturxPdf,
            static fn (string $catalog): string => (string) preg_replace('#/Metadata \d+ 0 R\n#', '', $catalog)
        );

        self::assertNull((new PdfInspector($pdf))->getXmpMetadata());
    }

    public function testGetXmpMetadataFallsBackToCatalogObjectWithoutTrailerRoot(): void
    {
        $pdf = (string) preg_replace('#(trailer\n<<\n/Size \d+\n)/Root#', '$1/Xoot', self::$facturxPdf, 1, $count);
        self::assertSame(1, $count);

        self::assertStringContainsString('<fx:ConformanceLevel>MINIMUM</fx:ConformanceLevel>', (string) (new PdfInspector($pdf))->getXmpMetadata());
    }

    public function testGetEmbeddedFileReturnsFacturxFile(): void
    {
        $file = (new PdfInspector(self::$facturxPdf))->getEmbeddedFile(Reader::ALLOWED_FILENAMES);

        self::assertNotNull($file);
        self::assertSame('factur-x.xml', $file->getFilename());
        self::assertStringContainsString('urn:factur-x.eu:1p0:minimum', (string) $file->getContent());
    }

    public function testGetEmbeddedFileReturnsNullWhenNoAllowedFilenameMatches(): void
    {
        self::assertNull((new PdfInspector(self::$facturxPdf))->getEmbeddedFile([Reader::ZUGFERD_FILENAME]));
    }

    public function testGetEmbeddedFileSkipsFilespecWithoutEmbeddedFileDictionary(): void
    {
        $pdf = PdfTamperer::replace(self::$facturxPdf, "/EF <<\n", "/EX <<\n");

        self::assertNull((new PdfInspector($pdf))->getEmbeddedFile(Reader::ALLOWED_FILENAMES));
    }

    public function testGetEmbeddedFileSkipsEmbeddedFileDictionaryWithoutStream(): void
    {
        $pdf = PdfTamperer::replace(self::$facturxPdf, "/EF <<\n/F ", "/EF <<\n/X ");

        self::assertNull((new PdfInspector($pdf))->getEmbeddedFile(Reader::ALLOWED_FILENAMES));
    }

    public function testGetEmbeddedFileReturnsNullContentForBrokenStreamReference(): void
    {
        $pdf = PdfTamperer::breakEmbeddedFileReference(self::$facturxPdf);

        $file = (new PdfInspector($pdf))->getEmbeddedFile(Reader::ALLOWED_FILENAMES);

        self::assertNotNull($file);
        self::assertSame('factur-x.xml', $file->getFilename());
        self::assertNull($file->getContent());
    }
}
