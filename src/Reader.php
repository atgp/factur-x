<?php

/*
 * This file is part of PHP Factur-X library.
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Atgp\FacturX;

use Atgp\FacturX\Exceptions\ExceptionInterface;
use Atgp\FacturX\Exceptions\Reader\EmbeddedFileNotReadableException;
use Atgp\FacturX\Exceptions\Reader\FilespecNotFoundException;
use Atgp\FacturX\Exceptions\Reader\InvalidXmlException;
use Atgp\FacturX\Exceptions\Reader\ReaderExceptionInterface;
use Atgp\FacturX\Exceptions\XmpValidator\XmpValidationFailureException;
use Atgp\FacturX\Utils\PdfInspector;

class Reader
{
    public const FACTURX_FILENAME = 'factur-x.xml';
    public const ZUGFERD_FILENAME = 'zugferd-invoice.xml';

    public const ALLOWED_FILENAMES = [self::FACTURX_FILENAME, self::ZUGFERD_FILENAME];

    public array $smalotPdfParserCfg = [];
    public ?\Smalot\PdfParser\Config $smalotPdfParserConfig = null;

    /**
     * Extracts Factur-X XML from Factur-X PDF.
     *
     * @param string   $pdfBinary        content of the PDF invoice
     * @param bool     $validateXsd      validates Factur-X XML against official XSD and throws exception if validation failed
     * @param string[] $allowedFilenames by default searchs zugferd and factur-x filenames
     * @param bool     $validateXmp      validates Factur-X XMP metadata (see XmpValidator) and throws exception on fatal errors (warnings are ignored).
     *                                   Legacy ZUGFeRD 1.0 / 2.0 PDF (zugferd-invoice.xml) always fail this validation.
     *
     * @throws ReaderExceptionInterface
     * @throws XmpValidationFailureException
     * @throws ExceptionInterface
     * @return string
     */
    public function extractXML(string $pdfBinary, bool $validateXsd = true, array $allowedFilenames = self::ALLOWED_FILENAMES, bool $validateXmp = false): string
    {
        try {
            $inspector = new PdfInspector($pdfBinary, $this->smalotPdfParserCfg, $this->smalotPdfParserConfig);
            $embeddedFile = $inspector->getEmbeddedFile($allowedFilenames);
        } catch (\Throwable $e) {
            throw new InvalidXmlException('Unable to get Factur-X Xml from PDF : '.$e->getMessage(), 0, $e);
        }

        if (null === $embeddedFile) {
            throw new FilespecNotFoundException('Factur-x Filespec not found.');
        }
        if (!$xml = $embeddedFile->getContent()) {
            throw new EmbeddedFileNotReadableException('Factur-x embedded file not readable.');
        }

        if ($validateXsd) {
            $validator = new XsdValidator();
            $validator->validateWithException($xml);
        }

        if ($validateXmp) {
            $xmpValidator = new XmpValidator();
            $xmpValidator->validateInspectorWithException($inspector);
        }

        return $xml;
    }
}
