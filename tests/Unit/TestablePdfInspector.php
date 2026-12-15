<?php

namespace Atgp\FacturX\Tests\Unit;

use Atgp\FacturX\Utils\EmbeddedFile;
use Atgp\FacturX\Utils\PdfInspector;

/**
 * Test-only PdfInspector returning a given XMP packet and embedded file without parsing any PDF.
 */
class TestablePdfInspector extends PdfInspector
{
    /**
     * @var string[]|null filenames passed to the last getEmbeddedFile() call
     */
    public ?array $requestedFilenames = null;

    private ?string $xmp;
    private ?EmbeddedFile $embeddedFile;

    public function __construct(?string $xmp, ?EmbeddedFile $embeddedFile)
    {
        $this->xmp = $xmp;
        $this->embeddedFile = $embeddedFile;
    }

    public function getXmpMetadata(): ?string
    {
        return $this->xmp;
    }

    public function getEmbeddedFile(array $allowedFilenames): ?EmbeddedFile
    {
        $this->requestedFilenames = $allowedFilenames;

        return $this->embeddedFile;
    }
}
