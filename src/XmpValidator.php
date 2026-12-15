<?php

/*
 * This file is part of PHP Factur-X library.
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Atgp\FacturX;

use Atgp\FacturX\Exceptions\XmpValidator\InvalidPdfException;
use Atgp\FacturX\Exceptions\XmpValidator\InvalidXmpException;
use Atgp\FacturX\Exceptions\XmpValidator\XmpValidationFailureException;
use Atgp\FacturX\Exceptions\XmpValidator\XmpValidatorExceptionInterface;
use Atgp\FacturX\Utils\EmbeddedFile;
use Atgp\FacturX\Utils\Exception\PdfParsingException;
use Atgp\FacturX\Utils\Exception\ProfileResolutionException;
use Atgp\FacturX\Utils\PdfInspector;
use Atgp\FacturX\Utils\ProfileHandler;
use Atgp\FacturX\Utils\XmlLoader;
use Atgp\FacturX\Xmp\FacturxXmpExtractor;
use Atgp\FacturX\Xmp\FacturxXmpProperties;
use Atgp\FacturX\Xmp\XmpValidationError;
use Smalot\PdfParser\Config;

/**
 * Validates the Factur-X XMP metadata of a PDF :
 *  Factur-X 1.10 §6.3.1, BR-HYBRID-03 to 10 and 13 to 15 business rules
 *
 * Fatal errors make the validation fail; warnings (BR-HYBRID-10, BR-HYBRID-15) are reported but the PDF stays valid.
 */
class XmpValidator
{
    public const NAMESPACE_URI = FacturxXmpExtractor::NAMESPACE_URI;
    public const PREFIX = FacturxXmpExtractor::PREFIX;
    public const DOCUMENT_TYPE = 'INVOICE';
    public const CONFORMANCE_LEVEL_XRECHNUNG = 'XRECHNUNG';

    /**
     * HybridDocumentFilename code list: xrechnung.xml for the XRECHNUNG profile, factur-x.xml otherwise.
     */
    public const DOCUMENT_FILENAME_FACTURX = Reader::FACTURX_FILENAME;
    public const DOCUMENT_FILENAME_XRECHNUNG = 'xrechnung.xml';
    public const DOCUMENT_FILENAMES = [self::DOCUMENT_FILENAME_FACTURX, self::DOCUMENT_FILENAME_XRECHNUNG];

    /**
     * HybridDocumentVersion code list (Factur-X 1.10): 1.0 is the expected version for the Factur-X profiles (BR-HYBRID-10),
     * the others are legacy notations, also used by XRECHNUNG for its own version convention (e.g. 2p1, §7.7).
     * Values outside this list are rejected by BR-HYBRID-09 (fatal for every profile), including "3.0" although §6.6
     * presents it as the preferred notation for XRechnung 3.0: the normative code list prevails until an erratum.
     */
    public const VERSION = '1.0';
    public const VERSIONS = [self::VERSION, '1p0', '2p0', '2p1', '2p2'];

    public const RULE_BR_HYBRID_03 = 'BR-HYBRID-03';
    public const RULE_BR_HYBRID_04 = 'BR-HYBRID-04';
    public const RULE_BR_HYBRID_05 = 'BR-HYBRID-05';
    public const RULE_BR_HYBRID_06 = 'BR-HYBRID-06';
    public const RULE_BR_HYBRID_07 = 'BR-HYBRID-07';
    public const RULE_BR_HYBRID_08 = 'BR-HYBRID-08';
    public const RULE_BR_HYBRID_09 = 'BR-HYBRID-09';
    public const RULE_BR_HYBRID_10 = 'BR-HYBRID-10';
    public const RULE_BR_HYBRID_13 = 'BR-HYBRID-13';
    public const RULE_BR_HYBRID_14 = 'BR-HYBRID-14';
    public const RULE_BR_HYBRID_15 = 'BR-HYBRID-15';
    public const RULE_ZUGFERD_UNSUPPORTED = 'XMP-ZUGFERD-UNSUPPORTED';

    protected FacturxXmpExtractor $extractor;

    /**
     * @var XmpValidationError[] fatal errors
     */
    protected array $errors = [];

    /**
     * @var XmpValidationError[]
     */
    protected array $warnings = [];

    protected array $smalotPdfParserCfg;
    protected ?Config $smalotPdfParserConfig;

    /**
     * @param array       $smalotPdfParserCfg    configuration of the Smalot parser used by validate() and validateWithException(),
     *                                           same as Reader::$smalotPdfParserCfg
     * @param Config|null $smalotPdfParserConfig same as Reader::$smalotPdfParserConfig
     */
    public function __construct(?FacturxXmpExtractor $extractor = null, array $smalotPdfParserCfg = [], ?Config $smalotPdfParserConfig = null)
    {
        $this->extractor = $extractor ?? new FacturxXmpExtractor();
        $this->smalotPdfParserCfg = $smalotPdfParserCfg;
        $this->smalotPdfParserConfig = $smalotPdfParserConfig;
    }

    /**
     * Validates the Factur-X XMP metadata of a PDF (bool).
     *
     * @throws InvalidPdfException
     */
    public function validate(string $pdfBinary): bool
    {
        $this->reset();

        return $this->validateInspector($this->createInspector($pdfBinary));
    }

    /**
     * Validates the Factur-X XMP metadata of a PDF and throws exception if encounters some errors.
     *
     * @throws XmpValidationFailureException
     * @throws XmpValidatorExceptionInterface
     */
    public function validateWithException(string $pdfBinary): void
    {
        $this->reset();
        $this->validateInspectorWithException($this->createInspector($pdfBinary));
    }

    /**
     * Validates the Factur-X XMP metadata of an already parsed PDF.
     * Returns false only when fatal errors are found: warnings do not make the validation fail.
     *
     * @throws InvalidPdfException
     */
    public function validateInspector(PdfInspector $inspector): bool
    {
        $this->reset();

        if (null === $properties = $this->extractProperties($inspector)) {
            return false;
        }
        $this->validateProperties($properties);

        try {
            $embeddedFile = $inspector->getEmbeddedFile(self::DOCUMENT_FILENAMES);
        } catch (\Throwable $e) {
            throw new InvalidPdfException('Unable to get embedded file from PDF : '.$e->getMessage(), 0, $e);
        }
        $this->validateAgainstEmbeddedFile($properties, $embeddedFile);

        return [] === $this->errors;
    }

    /**
     * @throws XmpValidationFailureException
     * @throws InvalidPdfException
     */
    public function validateInspectorWithException(PdfInspector $inspector): void
    {
        if (!$this->validateInspector($inspector)) {
            throw new XmpValidationFailureException($this->errors);
        }
    }

    /**
     * Returns the fatal errors of the last validation.
     *
     * @return XmpValidationError[]
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Returns the warnings of the last validation (rules that SHOULD be respected).
     *
     * @return XmpValidationError[]
     */
    public function getWarnings(): array
    {
        return $this->warnings;
    }

    /**
     * Forgets the results of the previous validation.
     */
    protected function reset(): void
    {
        $this->errors = $this->warnings = [];
    }

    /**
     * @throws InvalidPdfException
     */
    protected function createInspector(string $pdfBinary): PdfInspector
    {
        try {
            return new PdfInspector($pdfBinary, $this->smalotPdfParserCfg, $this->smalotPdfParserConfig);
        } catch (PdfParsingException $e) {
            throw new InvalidPdfException($e->getMessage(), 0, $e);
        }
    }

    /**
     * Returns the Factur-X properties, or records a BR-HYBRID-03 / ZUGFeRD error and returns null.
     */
    protected function extractProperties(PdfInspector $inspector): ?FacturxXmpProperties
    {
        if (null === $xmp = $inspector->getXmpMetadata()) {
            $this->addError(self::RULE_BR_HYBRID_03, 'XMP metadata not found in PDF catalog.');

            return null;
        }

        try {
            $properties = $this->extractor->extract($xmp);
        } catch (InvalidXmpException $e) {
            $this->addError(self::RULE_BR_HYBRID_03, $e->getMessage());

            return null;
        }
        if (null !== $properties) {
            return $properties;
        }

        if ($this->extractor->isLegacyZugferd($xmp)) {
            $this->addError(self::RULE_ZUGFERD_UNSUPPORTED, 'Legacy ZUGFeRD 1.0 / 2.0 XMP metadata is not supported by this validator.');
        } else {
            $this->addError(self::RULE_BR_HYBRID_03, 'Factur-X XMP extension schema properties not found.');
        }

        return null;
    }

    protected function validateProperties(FacturxXmpProperties $properties): void
    {
        $this->checkEquals(self::RULE_BR_HYBRID_04, 'namespace URI', self::NAMESPACE_URI, $properties->getNamespaceUri());
        $this->checkEquals(self::RULE_BR_HYBRID_05, 'namespace prefix', self::PREFIX, $properties->getPrefix());
        $this->checkEquals(self::RULE_BR_HYBRID_06, 'fx:DocumentType', self::DOCUMENT_TYPE, $properties->getDocumentType());
        // A missing or invalid conformance level (already reported) disables the checks depending on it
        $conformanceLevel = $this->checkInList(self::RULE_BR_HYBRID_07, 'fx:ConformanceLevel', static::getAllowedConformanceLevels(), $properties->getConformanceLevel())
            ? $properties->getConformanceLevel()
            : null;
        $this->checkDocumentFileName($properties->getDocumentFileName(), $conformanceLevel);
        $this->checkVersion($properties->getVersion(), $conformanceLevel);
    }

    /**
     * BR-HYBRID-08: the file name is in the HybridDocumentFilename code list and matches the conformance level.
     */
    protected function checkDocumentFileName(?string $documentFileName, ?string $conformanceLevel): void
    {
        if (!$this->checkInList(self::RULE_BR_HYBRID_08, 'fx:DocumentFileName', self::DOCUMENT_FILENAMES, $documentFileName)
            || null === $conformanceLevel) { // The conformance level is already reported during the 'checkInList'
            return;
        }

        $expected = static::getExpectedDocumentFileName($conformanceLevel);
        if ($expected !== $documentFileName) {
            $this->addError(self::RULE_BR_HYBRID_08, sprintf(
                "fx:DocumentFileName '%s' does not match fx:ConformanceLevel '%s', expected '%s'.",
                $documentFileName,
                $conformanceLevel,
                $expected
            ));
        }
    }

    /**
     * BR-HYBRID-09: the version is in the HybridDocumentVersion code list (fatal).
     * BR-HYBRID-10: for the Factur-X profiles, the version should be 1.0 (warning); XRECHNUNG has its own version convention.
     */
    protected function checkVersion(?string $version, ?string $conformanceLevel): void
    {
        if (!$this->checkInList(self::RULE_BR_HYBRID_09, 'fx:Version', self::VERSIONS, $version)
            || self::VERSION === $version
            || !in_array($conformanceLevel, ProfileHandler::XMP_CONFORMANCE_LEVELS, true)) { // no need to check RULE_BR_HYBRID_10 if XRECHNUNG or already invalid conformance level
            return;
        }

        $this->addWarning(self::RULE_BR_HYBRID_10, sprintf(
            "fx:Version '%s' should be '%s' for fx:ConformanceLevel '%s'.",
            $version,
            self::VERSION,
            $conformanceLevel
        ));
    }

    protected function checkEquals(string $rule, string $label, string $expected, ?string $actual): void
    {
        if ($expected === $actual) {
            return;
        }

        $this->addError($rule, null === $actual
            ? sprintf("Missing %s, expected '%s'.", $label, $expected)
            : sprintf("Invalid %s '%s', expected '%s'.", $label, $actual, $expected));
    }

    /**
     * Records an error when the value is missing or not allowed; returns whether the value is allowed.
     *
     * @param string[] $allowed
     */
    protected function checkInList(string $rule, string $label, array $allowed, ?string $actual): bool
    {
        if (in_array($actual, $allowed, true)) {
            return true;
        }

        $this->addError($rule, sprintf(
            '%s, expected one of: %s.',
            null === $actual ? 'Missing '.$label : sprintf("Invalid %s '%s'", $label, $actual),
            implode(', ', $allowed)
        ));

        return false;
    }

    protected function validateAgainstEmbeddedFile(FacturxXmpProperties $properties, ?EmbeddedFile $embeddedFile): void
    {
        if (null === $embeddedFile) {
            $this->addError(self::RULE_BR_HYBRID_13, sprintf(
                'No embedded file named %s found in PDF.',
                implode(' or ', self::DOCUMENT_FILENAMES)
            ));

            return;
        }

        $this->checkEmbeddedFileName($embeddedFile->getFilename(), $properties->getConformanceLevel());

        $documentFileName = $properties->getDocumentFileName();
        if (null !== $documentFileName && $documentFileName !== $embeddedFile->getFilename()) {
            $this->addError(self::RULE_BR_HYBRID_14, sprintf(
                "fx:DocumentFileName '%s' does not match embedded file name '%s'.",
                $documentFileName,
                $embeddedFile->getFilename()
            ));
        }

        // An unreadable or empty stream means the invoice is not actually embedded: there is nothing to cross-check the profile with
        $embeddedXml = $embeddedFile->getContent();
        if (null === $embeddedXml || '' === trim($embeddedXml)) {
            $this->addError(self::RULE_BR_HYBRID_13, sprintf(
                "Embedded file '%s' is %s.",
                $embeddedFile->getFilename(),
                null === $embeddedXml ? 'not readable' : 'empty'
            ));

            return;
        }

        $this->checkConformanceLevelMatchesProfile($properties->getConformanceLevel(), $embeddedXml);
    }

    /**
     * BR-HYBRID-13: the embedded file name matches the conformance level (xrechnung.xml for XRECHNUNG, factur-x.xml otherwise).
     */
    protected function checkEmbeddedFileName(string $embeddedFileName, ?string $conformanceLevel): void
    {
        // A missing or invalid conformance level is already reported by BR-HYBRID-07
        if (!in_array($conformanceLevel, static::getAllowedConformanceLevels(), true)) {
            return;
        }

        $expected = static::getExpectedDocumentFileName($conformanceLevel);
        if ($expected !== $embeddedFileName) {
            $this->addError(self::RULE_BR_HYBRID_13, sprintf(
                "Embedded file '%s' does not match fx:ConformanceLevel '%s', expected '%s'.",
                $embeddedFileName,
                $conformanceLevel,
                $expected
            ));
        }
    }

    /**
     * BR-HYBRID-15 (warning): the conformance level should match the profile of the embedded XML.
     */
    protected function checkConformanceLevelMatchesProfile(?string $conformanceLevel, string $embeddedXml): void
    {
        // Invalid values are already reported by BR-HYBRID-07; XRECHNUNG has no profile to cross-check.
        if (!in_array($conformanceLevel, ProfileHandler::XMP_CONFORMANCE_LEVELS, true)) {
            return;
        }

        try {
            $profile = $this->resolveProfile($embeddedXml);
        } catch (ProfileResolutionException $e) {
            $this->addWarning(self::RULE_BR_HYBRID_15, 'Unable to determine embedded XML profile : '.$e->getMessage());

            return;
        }

        if ((ProfileHandler::XMP_CONFORMANCE_LEVELS[$profile] ?? null) !== $conformanceLevel) {
            $this->addWarning(self::RULE_BR_HYBRID_15, sprintf(
                "fx:ConformanceLevel '%s' does not match embedded XML profile '%s'.",
                $conformanceLevel,
                $profile
            ));
        }
    }

    /**
     * @throws ProfileResolutionException
     */
    protected function resolveProfile(string $xml): string
    {
        if (null === $document = XmlLoader::load($xml)) {
            throw new ProfileResolutionException('Embedded XML is not well-formed.');
        }

        return strtolower(ProfileHandler::get($document));
    }

    protected function addError(string $rule, string $message): void
    {
        $this->errors[] = new XmpValidationError($rule, $message);
    }

    protected function addWarning(string $rule, string $message): void
    {
        $this->warnings[] = new XmpValidationError($rule, $message);
    }

    /**
     * @return string[]
     */
    protected static function getAllowedConformanceLevels(): array
    {
        return array_merge(array_values(ProfileHandler::XMP_CONFORMANCE_LEVELS), [self::CONFORMANCE_LEVEL_XRECHNUNG]);
    }

    /**
     * HybridDocumentFilename usage rule: xrechnung.xml for the XRECHNUNG profile, factur-x.xml for the others.
     */
    protected static function getExpectedDocumentFileName(string $conformanceLevel): string
    {
        return self::CONFORMANCE_LEVEL_XRECHNUNG === $conformanceLevel ? self::DOCUMENT_FILENAME_XRECHNUNG : self::DOCUMENT_FILENAME_FACTURX;
    }
}
