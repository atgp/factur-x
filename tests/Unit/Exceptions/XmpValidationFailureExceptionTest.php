<?php

namespace Atgp\FacturX\Tests\Unit\Exceptions;

use Atgp\FacturX\Exceptions\ExceptionInterface;
use Atgp\FacturX\Exceptions\XmpValidator\InvalidPdfException;
use Atgp\FacturX\Exceptions\XmpValidator\InvalidXmpException;
use Atgp\FacturX\Exceptions\XmpValidator\XmpValidationFailureException;
use Atgp\FacturX\Exceptions\XmpValidator\XmpValidatorExceptionInterface;
use Atgp\FacturX\Utils\Exception\PdfParsingException;
use Atgp\FacturX\Xmp\XmpValidationError;
use PHPUnit\Framework\TestCase;

class XmpValidationFailureExceptionTest extends TestCase
{
    public function testMessageListsErrorsAndGetErrorsReturnsThem(): void
    {
        $errors = [
            new XmpValidationError('BR-HYBRID-06', 'Missing fx:DocumentType.'),
            new XmpValidationError('BR-HYBRID-09', 'Missing fx:Version.'),
        ];

        $exception = new XmpValidationFailureException($errors);

        self::assertSame(
            'XMP metadata invalid : [BR-HYBRID-06] Missing fx:DocumentType.'.\PHP_EOL.'[BR-HYBRID-09] Missing fx:Version.',
            $exception->getMessage()
        );
        self::assertSame($errors, $exception->getErrors());
    }

    /**
     * @dataProvider exceptionClassProvider
     */
    public function testExceptionsBelongToLibraryHierarchy(string $class, string $interface): void
    {
        self::assertTrue(is_subclass_of($class, $interface));
        self::assertTrue(is_subclass_of($class, ExceptionInterface::class));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public function exceptionClassProvider(): array
    {
        return [
            'failure' => [XmpValidationFailureException::class, XmpValidatorExceptionInterface::class],
            'invalid pdf' => [InvalidPdfException::class, XmpValidatorExceptionInterface::class],
            'invalid xmp' => [InvalidXmpException::class, XmpValidatorExceptionInterface::class],
            'pdf parsing' => [PdfParsingException::class, ExceptionInterface::class],
        ];
    }
}
