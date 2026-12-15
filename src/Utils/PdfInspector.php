<?php

namespace Atgp\FacturX\Utils;

use Atgp\FacturX\Utils\Exception\PdfParsingException;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Document;
use Smalot\PdfParser\Parser;
use Smalot\PdfParser\PDFObject;

/**
 * Parses a PDF once (with smalot/pdfparser) and exposes the parts used by the library:
 * the document-level XMP metadata stream and the embedded Factur-X file.
 */
class PdfInspector
{
    protected Document $document;

    /**
     * @throws PdfParsingException
     */
    public function __construct(string $pdfBinary, array $smalotPdfParserCfg = [], ?Config $smalotPdfParserConfig = null)
    {
        try {
            $parser = new Parser($smalotPdfParserCfg, $smalotPdfParserConfig);
            $this->document = $parser->parseContent($pdfBinary);
        } catch (\Throwable $e) {
            throw new PdfParsingException('Unable to parse PDF : '.$e->getMessage(), 0, $e);
        }
    }

    /**
     * Returns the XMP metadata stream referenced by the /Metadata entry of the PDF catalog.
     * Page or image level /Metadata streams are ignored.
     */
    public function getXmpMetadata(): ?string
    {
        $catalog = $this->getCatalog();
        $content = null !== $catalog && $catalog->has('Metadata') ? $catalog->get('Metadata')->getContent() : null;

        return is_string($content) && '' !== $content ? $content : null;
    }

    /**
     * Returns the last embedded file whose Filespec /F name is allowed.
     * Mirrors the Filespec lookup of Reader::extractXML(), which is intentionally left untouched
     * (no behaviour change on the Reader extraction flow).
     *
     * @param string[] $allowedFilenames
     */
    public function getEmbeddedFile(array $allowedFilenames): ?EmbeddedFile
    {
        $embeddedFile = null;
        /** @var PDFObject $spec */
        foreach ($this->document->getObjectsByType('Filespec') as $spec) {
            $filename = $spec->get('F')->getContent();
            if (!in_array($filename, $allowedFilenames)) {
                continue;
            }
            // Not an embedded file
            if (!$spec->has('EF')) {
                continue;
            }
            $embeddedFileReference = $spec->get('EF');
            if (!$embeddedFileReference->has('F')) {
                // /EF /F contains reference to /EmbeddedFile object
                // (raw reference is not displayable with Smalot)
                continue;
            }
            // Smalot resolves embedded stream content directly (without need to search /EmbeddedFile by reference).
            // An unresolvable reference yields ElementMissing, whose getContent() returns false: report it as unreadable.
            $content = $embeddedFileReference->get('F')->getContent();
            $embeddedFile = new EmbeddedFile((string) $filename, is_string($content) ? $content : null);
        }

        return $embeddedFile;
    }

    /**
     * Returns the catalog referenced by the trailer /Root, i.e. the current revision of an incrementally updated PDF
     * (previous catalogs may remain in the file), or the first Catalog object for PDFs without a usable trailer /Root.
     */
    protected function getCatalog(): ?PDFObject
    {
        $root = $this->document->getTrailer()->get('Root');
        if ($root instanceof PDFObject) {
            return $root;
        }
        $catalogs = $this->document->getObjectsByType('Catalog');

        return [] === $catalogs ? null : reset($catalogs);
    }
}
