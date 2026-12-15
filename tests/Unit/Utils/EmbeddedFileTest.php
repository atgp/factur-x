<?php

namespace Atgp\FacturX\Tests\Unit\Utils;

use Atgp\FacturX\Utils\EmbeddedFile;
use PHPUnit\Framework\TestCase;

class EmbeddedFileTest extends TestCase
{
    public function testGetters(): void
    {
        $file = new EmbeddedFile('factur-x.xml', '<xml/>');

        self::assertSame('factur-x.xml', $file->getFilename());
        self::assertSame('<xml/>', $file->getContent());
    }

    public function testContentMayBeNull(): void
    {
        self::assertNull((new EmbeddedFile('factur-x.xml', null))->getContent());
    }
}
