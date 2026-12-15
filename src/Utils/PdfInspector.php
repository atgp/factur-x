<?php

namespace Atgp\FacturX\Utils;

use Atgp\FacturX\Smalot\ObjectStreamAwareParser;
use Atgp\FacturX\Utils\Exception\PdfParsingException;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Document;
use Smalot\PdfParser\Parser;
use Smalot\PdfParser\PDFObject;

/**
 * Parses a PDF with smalot/pdfparser and exposes the parts used by the library:
 * the document-level XMP metadata stream and the embedded Factur-X file.
 *
 * The PDF is parsed a second time with ObjectStreamAwareParser,
 *  when the parser of Smalot finds no embedded file although the PDF has object streams.
 */
class PdfInspector
{
    protected Document $document;

    protected string $pdfBinary;
    protected array $smalotPdfParserCfg;
    protected ?Config $smalotPdfParserConfig;

    /**
     * Result of the second parse (ObjectStreamAwareParser); stays null if that parse is not needed.
     */
    protected ?Document $objectStreamAwareDocument = null;
    protected bool $objectStreamAwareParseDone = false;

    /**
     * @throws PdfParsingException
     */
    public function __construct(string $pdfBinary, array $smalotPdfParserCfg = [], ?Config $smalotPdfParserConfig = null)
    {
        $this->pdfBinary = $pdfBinary;
        $this->smalotPdfParserCfg = $smalotPdfParserCfg;
        $this->smalotPdfParserConfig = $smalotPdfParserConfig;

        $this->document = $this->parse(new Parser($smalotPdfParserCfg, $smalotPdfParserConfig));
    }

    /**
     * Returns the XMP metadata stream referenced by the /Metadata entry of the PDF catalog.
     * Page or image level /Metadata streams are ignored.
     */
    public function getXmpMetadata(): ?string
    {
        $catalog = $this->getCatalog();
        if (null === $catalog) {
            return null;
        }
        if (!$catalog->has('Metadata')) {
            return null;
        }
        if (null === $content = $catalog->get('Metadata')->getContent()) {
            return null;
        }
        $content = trim($content);

        return '' === $content ? null : $content;
    }

    /**
     * Returns the last embedded file whose Filespec /F name is allowed.
     *
     * @param string[] $allowedFilenames
     *
     * @throws PdfParsingException if the second parse fails
     */
    public function getEmbeddedFile(array $allowedFilenames): ?EmbeddedFile
    {
        $embeddedFile = $this->findEmbeddedFile($this->document, $allowedFilenames);

        // Smalot loses the objects of some object streams (see ObjectStreamAwareParser)
        if (null === $embeddedFile && null !== $document = $this->getObjectStreamAwareDocument()) {
            $embeddedFile = $this->findEmbeddedFile($document, $allowedFilenames);
        }

        return $embeddedFile;
    }

    /**
     * @param string[] $allowedFilenames
     */
    protected function findEmbeddedFile(Document $document, array $allowedFilenames): ?EmbeddedFile
    {
        $embeddedFile = null;
        /** @var PDFObject $spec */
        foreach ($document->getObjectsByType('Filespec') as $spec) {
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
     * Parses the PDF with ObjectStreamAwareParser, at most once and only on demand.
     *
     * @throws PdfParsingException
     * @return Document|null       null if the PDF has no object stream
     */
    protected function getObjectStreamAwareDocument(): ?Document
    {
        if (!$this->objectStreamAwareParseDone) {
            if (1 === preg_match('~/Type\s*/ObjStm~', $this->pdfBinary)) {
                $this->objectStreamAwareDocument = $this->parse(
                    new ObjectStreamAwareParser($this->smalotPdfParserCfg, $this->smalotPdfParserConfig)
                );
            }
            $this->objectStreamAwareParseDone = true;
        }

        return $this->objectStreamAwareDocument;
    }

    /**
     * @throws PdfParsingException
     */
    protected function parse(Parser $parser): Document
    {
        try {
            return $parser->parseContent($this->pdfBinary);
        } catch (\Throwable $e) {
            throw new PdfParsingException('Unable to parse PDF : '.$e->getMessage(), 0, $e);
        }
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
