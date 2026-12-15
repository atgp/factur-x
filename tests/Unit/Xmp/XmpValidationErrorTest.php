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
        self::assertSame('[BR-HYBRID-06] Missing fx:DocumentType.', (string) $error);
    }
}
