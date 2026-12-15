<?php

namespace Atgp\FacturX\Tests\Unit;

use Atgp\FacturX\Exceptions\XmpValidator\InvalidPdfException;
use Atgp\FacturX\Exceptions\XmpValidator\XmpValidationFailureException;
use Atgp\FacturX\Tests\Unit\Xmp\XmpFixtureBuilder;
use Atgp\FacturX\Utils\EmbeddedFile;
use Atgp\FacturX\Utils\Exception\PdfParsingException;
use Atgp\FacturX\Utils\PdfInspector;
use Atgp\FacturX\Xmp\FacturxXmpExtractor;
use Atgp\FacturX\Xmp\XmpValidationError;
use Atgp\FacturX\XmpValidator;
use PHPUnit\Framework\TestCase;

class XmpValidatorTest extends TestCase
{
    private static string $minimumXml;

    public static function setUpBeforeClass(): void
    {
        self::$minimumXml = (string) file_get_contents(__DIR__.'/../fixtures/xml/facturx-minimum.xml');
    }

    public function testValidElementFormXmpIsValid(): void
    {
        $validator = new XmpValidator();

        self::assertTrue($validator->validateInspector(self::createInspector(XmpFixtureBuilder::build())));
        self::assertSame([], $validator->getErrors());
        self::assertSame([], $validator->getWarnings());
    }

    public function testValidAttributeFormXmpIsValid(): void
    {
        $xmp = XmpFixtureBuilder::build([], 'fx', FacturxXmpExtractor::NAMESPACE_URI, true);
        $validator = new XmpValidator();

        self::assertTrue($validator->validateInspector(self::createInspector($xmp)));
    }

    public function testMissingXmpIsReported(): void
    {
        self::assertValidationErrors(
            new TestablePdfInspector(null, self::createEmbeddedFile()),
            [['BR-HYBRID-03', 'XMP metadata not found in PDF catalog.']]
        );
    }

    public function testMalformedXmpIsReported(): void
    {
        self::assertValidationErrors(
            new TestablePdfInspector('<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF', self::createEmbeddedFile()),
            [['BR-HYBRID-03', 'XMP metadata is not well-formed XML.']]
        );
    }

    public function testXmpWithoutFacturxPropertiesIsReported(): void
    {
        self::assertValidationErrors(
            self::createInspector(XmpFixtureBuilder::buildWithoutFacturx()),
            [['BR-HYBRID-03', 'Factur-X XMP extension schema properties not found.']]
        );
    }

    /**
     * @dataProvider legacyZugferdXmpProvider
     */
    public function testLegacyZugferdXmpIsReportedAsUnsupported(string $xmp): void
    {
        self::assertValidationErrors(
            self::createInspector($xmp),
            [['XMP-ZUGFERD-UNSUPPORTED', 'Legacy ZUGFeRD 1.0 / 2.0 XMP metadata is not supported by this validator.']]
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public function legacyZugferdXmpProvider(): array
    {
        return [
            'ZUGFeRD 1.0' => [
                XmpFixtureBuilder::build(['ConformanceLevel' => 'BASIC'], 'zf', FacturxXmpExtractor::ZUGFERD1_NAMESPACE_URI),
            ],
            'ZUGFeRD 2.0' => [
                XmpFixtureBuilder::build(
                    ['DocumentFileName' => 'zugferd-invoice.xml', 'Version' => '2p0', 'ConformanceLevel' => 'EXTENDED'],
                    'zf',
                    FacturxXmpExtractor::ZUGFERD2_NAMESPACE_URI
                ),
            ],
        ];
    }

    /**
     * @dataProvider invalidPropertyProvider
     */
    public function testInvalidPropertyIsReported(string $xmp, string $expectedRule, string $expectedMessage): void
    {
        self::assertValidationErrors(self::createInspector($xmp), [[$expectedRule, $expectedMessage]]);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public function invalidPropertyProvider(): array
    {
        return [
            'namespace URI without trailing #' => [
                XmpFixtureBuilder::build([], 'fx', 'urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0'),
                'BR-HYBRID-04',
                "Invalid namespace URI 'urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0'",
            ],
            'lowercase namespace URI' => [
                XmpFixtureBuilder::build([], 'fx', 'urn:factur-x:pdfa:crossindustrydocument:invoice:1p0#'),
                'BR-HYBRID-04',
                "Invalid namespace URI 'urn:factur-x:pdfa:crossindustrydocument:invoice:1p0#'",
            ],
            'other prefix' => [
                XmpFixtureBuilder::build([], 'facturx'),
                'BR-HYBRID-05',
                "Invalid namespace prefix 'facturx', expected 'fx'.",
            ],
            'wrong DocumentType' => [
                XmpFixtureBuilder::build(['DocumentType' => 'ORDER']),
                'BR-HYBRID-06',
                "Invalid fx:DocumentType 'ORDER', expected 'INVOICE'.",
            ],
            'missing DocumentType' => [
                XmpFixtureBuilder::build(['DocumentType' => null]),
                'BR-HYBRID-06',
                "Missing fx:DocumentType, expected 'INVOICE'.",
            ],
            'unknown ConformanceLevel' => [
                XmpFixtureBuilder::build(['ConformanceLevel' => 'COMFORT']),
                'BR-HYBRID-07',
                "Invalid fx:ConformanceLevel 'COMFORT', expected one of: MINIMUM, BASIC WL, BASIC, EN 16931, EXTENDED, XRECHNUNG.",
            ],
            'lowercase ConformanceLevel' => [
                XmpFixtureBuilder::build(['ConformanceLevel' => 'minimum']),
                'BR-HYBRID-07',
                "Invalid fx:ConformanceLevel 'minimum'",
            ],
            'missing ConformanceLevel' => [
                XmpFixtureBuilder::build(['ConformanceLevel' => null]),
                'BR-HYBRID-07',
                'Missing fx:ConformanceLevel, expected one of:',
            ],
            'missing DocumentFileName' => [
                XmpFixtureBuilder::build(['DocumentFileName' => null]),
                'BR-HYBRID-08',
                'Missing fx:DocumentFileName, expected one of: factur-x.xml, xrechnung.xml.',
            ],
            'missing Version' => [
                XmpFixtureBuilder::build(['Version' => null]),
                'BR-HYBRID-09',
                'Missing fx:Version, expected one of: 1.0, 1p0, 2p0, 2p1, 2p2.',
            ],
            'Version not in code list' => [
                XmpFixtureBuilder::build(['Version' => '1.1']),
                'BR-HYBRID-09',
                "Invalid fx:Version '1.1', expected one of: 1.0, 1p0, 2p0, 2p1, 2p2.",
            ],
        ];
    }

    public function testWrongDocumentFileNameIsReported(): void
    {
        // The embedded file is valid (factur-x.xml): the wrong fx:DocumentFileName also breaks BR-HYBRID-14.
        $xmp = XmpFixtureBuilder::build(['DocumentFileName' => 'invoice.xml']);

        self::assertValidationErrors(self::createInspector($xmp), [
            ['BR-HYBRID-08', "Invalid fx:DocumentFileName 'invoice.xml', expected one of: factur-x.xml, xrechnung.xml."],
            ['BR-HYBRID-14', "fx:DocumentFileName 'invoice.xml' does not match embedded file name 'factur-x.xml'."],
        ]);
    }

    public function testErrorsAreAccumulated(): void
    {
        $xmp = XmpFixtureBuilder::build(['DocumentType' => 'ORDER', 'Version' => '2.0']);

        self::assertValidationErrors(self::createInspector($xmp), [
            ['BR-HYBRID-06', "Invalid fx:DocumentType 'ORDER'"],
            ['BR-HYBRID-09', "Invalid fx:Version '2.0'"],
        ]);
    }

    public function testErrorsAndWarningsAreResetBetweenCalls(): void
    {
        $validator = new XmpValidator();
        $validator->validateInspector(self::createInspector(XmpFixtureBuilder::build(['DocumentType' => 'ORDER', 'ConformanceLevel' => 'EXTENDED'])));
        self::assertNotEmpty($validator->getErrors());
        self::assertNotEmpty($validator->getWarnings());

        self::assertTrue($validator->validateInspector(self::createInspector(XmpFixtureBuilder::build())));
        self::assertSame([], $validator->getErrors());
        self::assertSame([], $validator->getWarnings());
    }

    public function testValidateInspectorWithExceptionThrowsOnInvalidXmp(): void
    {
        $validator = new XmpValidator();

        try {
            $validator->validateInspectorWithException(self::createInspector(XmpFixtureBuilder::build(['DocumentType' => 'ORDER'])));
            self::fail('XmpValidationFailureException expected');
        } catch (XmpValidationFailureException $e) {
            self::assertStringContainsString('[BR-HYBRID-06]', $e->getMessage());
            self::assertCount(1, $e->getErrors());
            self::assertSame($validator->getErrors(), $e->getErrors());
        }
    }

    public function testValidateInspectorWithExceptionPassesOnValidXmp(): void
    {
        (new XmpValidator())->validateInspectorWithException(self::createInspector(XmpFixtureBuilder::build()));

        $this->addToAssertionCount(1);
    }

    public function testValidateInspectorWithExceptionIgnoresWarnings(): void
    {
        $validator = new XmpValidator();
        $validator->validateInspectorWithException(self::createInspector(XmpFixtureBuilder::build(['ConformanceLevel' => 'EXTENDED'])));

        self::assertCount(1, $validator->getWarnings());
    }

    public function testValidateReportsMissingXmpOfBlankPdf(): void
    {
        $validator = new XmpValidator();

        self::assertFalse($validator->validate(self::generateBlankPdf()));
        self::assertSame('BR-HYBRID-03', $validator->getErrors()[0]->getRule());
    }

    public function testValidateWithExceptionThrowsForBlankPdf(): void
    {
        $this->expectException(XmpValidationFailureException::class);
        $this->expectExceptionMessage('[BR-HYBRID-03]');
        (new XmpValidator())->validateWithException(self::generateBlankPdf());
    }

    public function testValidateThrowsInvalidPdfExceptionForGarbageBinary(): void
    {
        $this->expectException(InvalidPdfException::class);
        $this->expectExceptionMessage('Unable to parse PDF');
        (new XmpValidator())->validate('this is not a pdf at all %%%');
    }

    public function testResultsOfPreviousValidationAreForgottenWhenPdfCannotBeParsed(): void
    {
        $validator = new XmpValidator();
        self::assertFalse($validator->validateInspector(new TestablePdfInspector(null, self::createEmbeddedFile())));
        self::assertCount(1, $validator->getErrors());

        try {
            $validator->validate('this is not a pdf at all %%%');
            self::fail('InvalidPdfException expected');
        } catch (InvalidPdfException $e) {
            self::assertSame([], $validator->getErrors());
            self::assertSame([], $validator->getWarnings());
        }
    }

    public function testValidateWithExceptionThrowsInvalidPdfExceptionForGarbageBinary(): void
    {
        $this->expectException(InvalidPdfException::class);
        (new XmpValidator())->validateWithException('this is not a pdf at all %%%');
    }

    public function testValidateUsesSmalotConfiguration(): void
    {
        // Same-length corruption of the compressed page content: Smalot ignores decoding errors unless told otherwise
        $pdf = (string) preg_replace_callback(
            '#(/Filter /FlateDecode.*?stream\n)(.+?)(\nendstream)#s',
            static fn (array $matches): string => $matches[1].str_repeat('A', strlen($matches[2])).$matches[3],
            self::generateBlankPdf(),
            1,
            $count
        );
        self::assertSame(1, $count);

        self::assertFalse((new XmpValidator())->validate($pdf));

        $this->expectException(InvalidPdfException::class);
        (new XmpValidator(null, ['ignore_filter_decoding_errors' => false]))->validate($pdf);
    }

    public function testEmbeddedFileLookupFailureIsReportedAsInvalidPdf(): void
    {
        $inspector = new class(XmpFixtureBuilder::build(), null) extends TestablePdfInspector {
            public function getEmbeddedFile(array $allowedFilenames): ?EmbeddedFile
            {
                throw new PdfParsingException('Unable to parse PDF : second parse failed');
            }
        };

        $this->expectException(InvalidPdfException::class);
        $this->expectExceptionMessage('Unable to parse PDF : second parse failed');
        (new XmpValidator())->validateInspector($inspector);
    }

    public function testMissingEmbeddedFileIsReported(): void
    {
        $inspector = new TestablePdfInspector(XmpFixtureBuilder::build(), null);

        self::assertValidationErrors($inspector, [['BR-HYBRID-13', 'No embedded file named factur-x.xml or xrechnung.xml found in PDF.']]);
        self::assertSame(['factur-x.xml', 'xrechnung.xml'], $inspector->requestedFilenames);
    }

    public function testDocumentFileNameNotMatchingEmbeddedFileIsReported(): void
    {
        // fx:DocumentFileName is consistent with fx:ConformanceLevel: only the embedded file name is wrong,
        // which breaks both BR-HYBRID-13 (name expected for the profile) and BR-HYBRID-14 (name declared in the XMP).
        $inspector = new TestablePdfInspector(XmpFixtureBuilder::build(), new EmbeddedFile('xrechnung.xml', self::$minimumXml));

        self::assertValidationErrors($inspector, [
            ['BR-HYBRID-13', "Embedded file 'xrechnung.xml' does not match fx:ConformanceLevel 'MINIMUM', expected 'factur-x.xml'."],
            ['BR-HYBRID-14', "fx:DocumentFileName 'factur-x.xml' does not match embedded file name 'xrechnung.xml'."],
        ]);
    }

    public function testConformanceLevelNotMatchingEmbeddedProfileIsAWarning(): void
    {
        $xmp = XmpFixtureBuilder::build(['ConformanceLevel' => 'EXTENDED']);

        self::assertValidationWarnings(self::createInspector($xmp), [
            ['BR-HYBRID-15', "fx:ConformanceLevel 'EXTENDED' does not match embedded XML profile 'minimum'."],
        ]);
    }

    /**
     * @dataProvider facturxFixtureProvider
     */
    public function testConformanceLevelMatchingEmbeddedProfileIsValid(string $fixture, string $conformanceLevel): void
    {
        $xml = (string) file_get_contents(__DIR__.'/../fixtures/xml/'.$fixture);
        $inspector = new TestablePdfInspector(
            XmpFixtureBuilder::build(['ConformanceLevel' => $conformanceLevel]),
            new EmbeddedFile('factur-x.xml', $xml)
        );
        $validator = new XmpValidator();

        self::assertTrue($validator->validateInspector($inspector));
        self::assertSame([], $validator->getWarnings());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public function facturxFixtureProvider(): array
    {
        return [
            'minimum' => ['facturx-minimum.xml', 'MINIMUM'],
            'basicwl' => ['facturx-basicwl.xml', 'BASIC WL'],
            'basic' => ['facturx-basic.xml', 'BASIC'],
            'en16931' => ['facturx-en16931.xml', 'EN 16931'],
            'extended' => ['facturx-extended.xml', 'EXTENDED'],
        ];
    }

    /**
     * @dataProvider xrechnungVersionProvider
     */
    public function testXrechnungIsValidWithoutWarning(string $version): void
    {
        $validator = new XmpValidator();

        self::assertTrue($validator->validateInspector(self::createXrechnungInspector($version)));
        self::assertSame([], $validator->getErrors());
        self::assertSame([], $validator->getWarnings());
    }

    /**
     * @return array<string, array{string}>
     */
    public function xrechnungVersionProvider(): array
    {
        return [
            'current version' => ['1.0'],
            'XRechnung version convention' => ['2p1'],
        ];
    }

    /**
     * @dataProvider documentFileNameNotMatchingConformanceLevelProvider
     */
    public function testDocumentFileNameNotMatchingConformanceLevelIsReported(string $conformanceLevel, string $fileName, string $expectedFileName): void
    {
        // The embedded file carries the same name: BR-HYBRID-14 is not raised, but BR-HYBRID-13 is.
        $inspector = new TestablePdfInspector(
            XmpFixtureBuilder::build(['ConformanceLevel' => $conformanceLevel, 'DocumentFileName' => $fileName]),
            new EmbeddedFile($fileName, self::$minimumXml)
        );

        self::assertValidationErrors($inspector, [
            ['BR-HYBRID-08', sprintf("fx:DocumentFileName '%s' does not match fx:ConformanceLevel '%s', expected '%s'.", $fileName, $conformanceLevel, $expectedFileName)],
            ['BR-HYBRID-13', sprintf("Embedded file '%s' does not match fx:ConformanceLevel '%s', expected '%s'.", $fileName, $conformanceLevel, $expectedFileName)],
        ]);
    }

    /**
     * @dataProvider documentFileNameNotMatchingConformanceLevelProvider
     */
    public function testEmbeddedFileNotMatchingConformanceLevelIsReportedWithoutDocumentFileName(string $conformanceLevel, string $fileName, string $expectedFileName): void
    {
        // Without fx:DocumentFileName, BR-HYBRID-14 cannot be checked: only BR-HYBRID-13 reports the wrong embedded file.
        $inspector = new TestablePdfInspector(
            XmpFixtureBuilder::build(['ConformanceLevel' => $conformanceLevel, 'DocumentFileName' => null]),
            new EmbeddedFile($fileName, self::$minimumXml)
        );

        self::assertValidationErrors($inspector, [
            ['BR-HYBRID-08', 'Missing fx:DocumentFileName'],
            ['BR-HYBRID-13', sprintf("Embedded file '%s' does not match fx:ConformanceLevel '%s', expected '%s'.", $fileName, $conformanceLevel, $expectedFileName)],
        ]);
    }

    /**
     * @return array<string, array{string, string, string}> conformance level, wrong file name, expected file name
     */
    public function documentFileNameNotMatchingConformanceLevelProvider(): array
    {
        return [
            'xrechnung.xml with a Factur-X profile' => ['MINIMUM', 'xrechnung.xml', 'factur-x.xml'],
            'factur-x.xml with XRECHNUNG' => ['XRECHNUNG', 'factur-x.xml', 'xrechnung.xml'],
        ];
    }

    /**
     * @dataProvider legacyVersionProvider
     */
    public function testLegacyVersionWithFacturxProfileIsAWarning(string $version): void
    {
        self::assertValidationWarnings(self::createInspector(XmpFixtureBuilder::build(['Version' => $version])), [
            ['BR-HYBRID-10', sprintf("fx:Version '%s' should be '1.0' for fx:ConformanceLevel 'MINIMUM'.", $version)],
        ]);
    }

    /**
     * @return array<string, array{string}>
     */
    public function legacyVersionProvider(): array
    {
        return [
            '1p0' => ['1p0'],
            '2p0' => ['2p0'],
            '2p1' => ['2p1'],
            '2p2' => ['2p2'],
        ];
    }

    public function testChecksDependingOnConformanceLevelAreSkippedWhenItIsInvalid(): void
    {
        // COMFORT is an Order-X level: BR-HYBRID-07 only, no BR-HYBRID-08 / BR-HYBRID-13 consistency error, no BR-HYBRID-10 warning.
        $xmp = XmpFixtureBuilder::build(['ConformanceLevel' => 'COMFORT', 'Version' => '2p0']);
        $validator = new XmpValidator();

        self::assertFalse($validator->validateInspector(self::createInspector($xmp)));
        self::assertCount(1, $validator->getErrors());
        self::assertSame('BR-HYBRID-07', $validator->getErrors()[0]->getRule());
        self::assertSame([], $validator->getWarnings());
    }

    /**
     * @dataProvider unreadableEmbeddedFileProvider
     */
    public function testUnreadableEmbeddedFileIsReported(array $properties, string $fileName): void
    {
        // The embedded stream cannot be read: the invoice is not actually embedded (fatal), and the profile cross-check (BR-HYBRID-15) is skipped.
        $inspector = new TestablePdfInspector(XmpFixtureBuilder::build($properties), new EmbeddedFile($fileName, null));
        $validator = new XmpValidator();

        self::assertFalse($validator->validateInspector($inspector));
        self::assertIssues([['BR-HYBRID-13', sprintf("Embedded file '%s' is not readable.", $fileName)]], $validator->getErrors());
        self::assertSame([], $validator->getWarnings());
    }

    /**
     * @return array<string, array{array<string, string>, string}> XMP properties, embedded file name
     */
    public function unreadableEmbeddedFileProvider(): array
    {
        return [
            'Factur-X profile' => [[], 'factur-x.xml'],
            'XRECHNUNG' => [['ConformanceLevel' => 'XRECHNUNG', 'DocumentFileName' => 'xrechnung.xml'], 'xrechnung.xml'],
        ];
    }

    /**
     * @dataProvider emptyEmbeddedXmlProvider
     */
    public function testEmptyEmbeddedFileIsReported(string $embeddedXml): void
    {
        // Same as an unreadable stream: fatal, and the profile cross-check (BR-HYBRID-15) is skipped.
        $inspector = new TestablePdfInspector(XmpFixtureBuilder::build(), new EmbeddedFile('factur-x.xml', $embeddedXml));
        $validator = new XmpValidator();

        self::assertFalse($validator->validateInspector($inspector));
        self::assertIssues([['BR-HYBRID-13', "Embedded file 'factur-x.xml' is empty."]], $validator->getErrors());
        self::assertSame([], $validator->getWarnings());
    }

    /**
     * @return array<string, array{string}>
     */
    public function emptyEmbeddedXmlProvider(): array
    {
        return [
            'empty' => [''],
            'white-space only' => [" \n"],
        ];
    }

    /**
     * @dataProvider unresolvableEmbeddedXmlProvider
     */
    public function testUnresolvableEmbeddedProfileIsAWarning(string $embeddedXml): void
    {
        $inspector = new TestablePdfInspector(XmpFixtureBuilder::build(), new EmbeddedFile('factur-x.xml', $embeddedXml));

        self::assertValidationWarnings($inspector, [['BR-HYBRID-15', 'Unable to determine embedded XML profile']]);
    }

    /**
     * @return array<string, array{string}>
     */
    public function unresolvableEmbeddedXmlProvider(): array
    {
        return [
            'malformed XML' => ['not xml'],
            'XML without profile' => ['<root/>'],
        ];
    }

    /**
     * Asserts that the validation fails with exactly the given fatal errors.
     *
     * @param array<int, array{string, string}> $expectedErrors list of [rule, message fragment], in order
     */
    private static function assertValidationErrors(PdfInspector $inspector, array $expectedErrors): void
    {
        $validator = new XmpValidator();

        self::assertFalse($validator->validateInspector($inspector));
        self::assertIssues($expectedErrors, $validator->getErrors());
    }

    /**
     * Asserts that the validation passes with exactly the given warnings.
     *
     * @param array<int, array{string, string}> $expectedWarnings list of [rule, message fragment], in order
     */
    private static function assertValidationWarnings(PdfInspector $inspector, array $expectedWarnings): void
    {
        $validator = new XmpValidator();

        self::assertTrue($validator->validateInspector($inspector), implode(\PHP_EOL, array_map('strval', $validator->getErrors())));
        self::assertIssues($expectedWarnings, $validator->getWarnings());
    }

    /**
     * @param array<int, array{string, string}> $expected list of [rule, message fragment], in order
     * @param XmpValidationError[]              $actual
     */
    private static function assertIssues(array $expected, array $actual): void
    {
        self::assertCount(count($expected), $actual, implode(\PHP_EOL, array_map('strval', $actual)));
        foreach ($expected as $index => [$rule, $message]) {
            self::assertSame($rule, $actual[$index]->getRule());
            self::assertStringContainsString($message, $actual[$index]->getMessage());
        }
    }

    /**
     * XRECHNUNG XMP with its own file name. The embedded content has no Factur-X profile on purpose:
     * resolving it would raise a BR-HYBRID-15 warning, but the profile cross-check is skipped for XRECHNUNG.
     */
    private static function createXrechnungInspector(string $version): TestablePdfInspector
    {
        return new TestablePdfInspector(
            XmpFixtureBuilder::build(['ConformanceLevel' => 'XRECHNUNG', 'DocumentFileName' => 'xrechnung.xml', 'Version' => $version]),
            new EmbeddedFile('xrechnung.xml', '<root/>')
        );
    }

    private static function createInspector(string $xmp): TestablePdfInspector
    {
        return new TestablePdfInspector($xmp, self::createEmbeddedFile());
    }

    private static function createEmbeddedFile(): EmbeddedFile
    {
        return new EmbeddedFile('factur-x.xml', self::$minimumXml);
    }

    private static function generateBlankPdf(): string
    {
        $pdf = new \setasign\Fpdi\Fpdi();
        $pdf->AddPage();

        return $pdf->Output('S');
    }
}
