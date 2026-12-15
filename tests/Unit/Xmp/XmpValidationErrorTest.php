<?php

namespace Atgp\FacturX\Tests\Unit\Xmp;

use Atgp\FacturX\Xmp\XmpValidationError;
use PHPUnit\Framework\TestCase;

class XmpValidationErrorTest extends TestCase
{
    public function testGettersAndStringRepresentation(): void
    {
        $error = new XmpValidationError('BR-HYBRID-06', 'Missing fx:DocumentType.');

        self::assertSame('BR-HYBRID-06', $error->getRule());
        self::assertSame('Missing fx:DocumentType.', $error->getMessage());
        self::assertSame(XmpValidationError::LEVEL_FATAL, $error->getLevel());
        self::assertSame('[BR-HYBRID-06] Missing fx:DocumentType.', (string) $error);
    }

    public function testWarningLevel(): void
    {
        $warning = new XmpValidationError('BR-HYBRID-10', "fx:Version '2p0' should be '1.0'.", XmpValidationError::LEVEL_WARNING);

        self::assertSame(XmpValidationError::LEVEL_WARNING, $warning->getLevel());
        self::assertSame("[BR-HYBRID-10] fx:Version '2p0' should be '1.0'.", (string) $warning);
    }
}
