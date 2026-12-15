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
}
