PHP Factur-X library
------------------

Factur-X is a Franco-German e-invoicing standard which complies with the European e-invoicing standard [EN 16931](https://ec.europa.eu/digital-building-blocks/wikis/display/DIGITAL/Obtaining+a+copy+of+the+European+standard+on+eInvoicing). 
The Factur-X specifications are available on the [FNFE-MPE](http://fnfe-mpe.org/factur-x/) website in English and French. 
The Factur-X standard is also called [ZUGFeRD](https://www.ferd-net.de/download-zugferd) in Germany.

This library enable you to manage your Factur-X PDF invoices files :
* **Generate Factur-X PDF invoice** from regular PDF invoice and Factur-X XML file
    * Using [setasign\Fpdi](https://github.com/Setasign/FPDI) 
* **Extract Factur-X XML** from Factur-X PDF invoice
    * Using [Smalot\PdfParser](https://github.com/smalot/pdfparser)
* **Validate Factur-X XML** against the official Factur-X XML Schema Definition
    * Using PHP native libxml functions
* **Validate Factur-X XMP metadata** of a Factur-X PDF invoice against the Factur-X 1.10 hybrid business rules (BR-HYBRID)
    * Using [Smalot\PdfParser](https://github.com/smalot/pdfparser) and PHP native DOM functions

Table of contents:
------------------

- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [License](#license)
- [Changelog](#changelog)
- [Contributing](CONTRIBUTING.md)

Requirements
------------
- PHP 7.4+
- Composer
- [FPDI](https://github.com/Setasign/FPDI) (MIT License)
- [Smalot](https://github.com/smalot/pdfparser) (LGPL License)


Installation
------------

#### Install with Composer

```bash
composer require atgp/factur-x
```

Usage
-----
You can see the code from test page from "tests" directory, also here some simple examples of implementation.

#### Generate a Factur-X PDF invoice

```php
<?php
// Include or autoload (with Composer) all library classes

// Generates Factur-X PDF invoice from PDF and Factur-X XML
// (the XML is validated against the official XSD by default: 4th argument $validateXSD)
$writer = new \Atgp\FacturX\Writer();
$facturxPdf = $writer->generate($pdf, $facturxXml);
```

#### Extract the Factur-X XML

```php
// Extracts Factur-X XML (validated against the official XSD by default: 2nd argument $validateXsd)
$reader = new \Atgp\FacturX\Reader();
$facturxXml = $reader->extractXML($facturxPdf);

// ... and also validates the XMP metadata of the PDF (opt-in, disabled by default: 4th argument $validateXmp)
// Only fatal errors throw an XmpValidationFailureException, warnings never block the extraction
$facturxXml = $reader->extractXML($facturxPdf, true, \Atgp\FacturX\Reader::ALLOWED_FILENAMES, true);
```

#### Validate (standalone validators)

Both validators can be used on their own, independently of `Reader` and `Writer` (e.g. to check a received invoice before processing it):

| Validator | Input | Checks | Results |
|---|---|---|---|
| `XsdValidator` | Factur-X XML (string) | XML against the official XSD of its profile (auto-detected or given) | `getErrors()`, `getXmlErrors()` |
| `XmpValidator` | Factur-X PDF (binary string) | XMP metadata `fx` properties (Factur-X 1.10 BR-HYBRID-03 to 10 and 13 to 15, hybrid code lists) and cross-checks with the embedded file | `getErrors()` (fatal), `getWarnings()` |

Each one offers a boolean method (`validate()`) and a method throwing an exception on failure (`validateWithException()`).

```php
// Validates Factur-X XML against official Factur-X XML Schema Definition
$validator = new \Atgp\FacturX\XsdValidator();
if (false === ($isValid = $validator->validate($facturxXml))) {
    var_dump($validator->getErrors());
}
// ... or throw exceptions if error(s) are occurred
$validator->validateWithException($facturxXml);

// Validates Factur-X XMP metadata of a PDF (Factur-X 1.10 §6.3.1, BR-HYBRID rules and hybrid code lists)
$xmpValidator = new \Atgp\FacturX\XmpValidator();
if (!$xmpValidator->validate($facturxPdf)) {
    foreach ($xmpValidator->getErrors() as $error) {
        echo $error, PHP_EOL; // e.g. "[BR-HYBRID-14] fx:DocumentFileName 'factur-x.xml' does not match embedded file name 'xrechnung.xml'."
    }
}
// Warnings (BR-HYBRID-10, BR-HYBRID-15) are reported but do not make the validation fail
foreach ($xmpValidator->getWarnings() as $warning) {
    echo $warning, PHP_EOL; // e.g. "[BR-HYBRID-15] fx:ConformanceLevel 'EXTENDED' does not match embedded XML profile 'minimum'."
}
// ... or throw exception if fatal error(s) are occurred
try {
    $xmpValidator->validateWithException($facturxPdf);
} catch (\Atgp\FacturX\Exceptions\XmpValidator\XmpValidationFailureException $e) {
    $errors = $e->getErrors(); // typed errors: getRule(), getMessage(), getLevel()
} catch (\Atgp\FacturX\Exceptions\XmpValidator\InvalidPdfException $e) {
    // the PDF itself cannot be parsed
}

// With a custom Smalot PdfParser configuration, validate an already parsed PDF
$inspector = new \Atgp\FacturX\Utils\PdfInspector($facturxPdf, $smalotPdfParserCfg, $smalotPdfParserConfig);
$xmpValidator->validateInspector($inspector);
```

Notes on `XmpValidator`:
- Legacy ZUGFeRD 1.0 / 2.0 XMP metadata (`zugferd-invoice.xml`) is not supported and always reported as a fatal `XMP-ZUGFERD-UNSUPPORTED` error.
- BR-HYBRID-11 (`/AFRelationship`), BR-HYBRID-12 (embedding method) and BR-HYBRID-16 and above are not checked.

More options are available, look at source code for more information.

License
-------
This project is licensed under MIT License

Changelog
---------

- v3.6.0 : unreleased
   - (validator) Add standalone `XmpValidator` to validate Factur-X XMP metadata (Factur-X 1.10 BR-HYBRID-03 to 10 and 13 to 15, hybrid code lists, fatal errors and warnings) with cross-checks against the embedded file ; legacy ZUGFeRD 1.0 / 2.0 XMP is reported as unsupported
   - (reader) Add opt-in `$validateXmp` option to `Reader::extractXML()` (disabled by default, extraction flow unchanged ; the PDF is parsed a second time when enabled)
   - (utils) Add `PdfInspector` (XMP metadata of the current revision catalog, embedded file access) and `XmlLoader` ; move XMP conformance levels to `ProfileHandler` (`Writer::XMP_CONFORMANCE_LEVELS` kept as an alias)
   - (doc) Detail standalone usage of `XsdValidator` and `XmpValidator` ; fix syntax error in the `XsdValidator` example
- v3.5.1 : 2026-11-24
  - (reader) Fix Filespec not found on PDF whose object stream offsets count the white-space following the offsets table
- v3.5.0 : 2026-08-18
   - Upgrade XSD Schemas to 1.09
- v3.4.1 : 2026-07-15
   - Fix typo in Fdpi `OuputCondition`
- v3.4.0 : 2026-07-06
   - Register CII namespaces on XPath to support custom aliases
- v3.3.0 : 2026-04-17
    - Fix automatic tests for PHP 7.4
    - Add .gitattributes to exclude files from composer
- v3.2.0 : 2026-03-12
    - Cover library with automatic tests
- v3.1.0 : 2026-02-25
    - (reader/validator/writer) Handle invalid XML
    - (utils) Remove useless ProfileHandler::getFromXml() method
- v3.0.0 : 2026-01-28
    - (reader/validator/writer) Throw custom exception to facilitate exception handling
- v2.5.0 : 2026-01-09
    - (validator) Upgrade Factur-x XSD to v1.08 — Applicable from 15 January 2026
    - (validator) Handle all codes that can be used for credit notes
- v2.4.1 : 2025-11-18
  - (reader) Remove backtrace from thrown exception message
- v2.4.0 : 2025-09-24
  - (validator) Upgrade Factur-x XSD to v1.07.3
- v2.3.1 : 2025-03-14
  - (writer) Fix binary content indicator in header
- v2.3.0 : 2024-12-11
  - (ci) Add Github CI : php-stan for PHP versions between 7.4 and 8.4
- v2.2.1 : 2024-10-28
  - (reader) Clarify reader extraction method
- v2.2.0 : 2024-10-28
  - (validator) Upgrade Factur-x XSD to v1.0.7 
- v2.1.0 : 2024-02-26
  - (reader) Allow to configure Smalot pdf parser
- v2.0.0 [BC] : 2023-11-06
  - Requires php 7.4+
  - Refactor classes to clarify uses
  - Simplify requirements for "smalot/pdfparser"
  - Import external links on generated factur-x pdf
- v1.1.0 : 2019-01-09
  - Upgrade Factur-x xsd to v1.0.06
  - Fix PDF-A compliance regarding endobj and ICC profile
- v1.0.0 : 2019-01-09
  - Requires php 5.6+
  - First version of the library to read, check and write factur-x documents
