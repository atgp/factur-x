<?php

namespace Atgp\FacturX\Tests\Integration;

use PHPUnit\Framework\Assert;

/**
 * Same-length byte replacements on generated PDFs, so that xref offsets stay valid.
 */
class PdfTamperer
{
    public static function replace(string $pdf, string $search, string $replace): string
    {
        Assert::assertSame(strlen($search), strlen($replace), 'Replacement must keep the same length to preserve PDF offsets');
        $tampered = str_replace($search, $replace, $pdf);
        Assert::assertNotSame($pdf, $tampered, sprintf('"%s" not found in PDF', $search));

        return $tampered;
    }

    /**
     * Points every /EF /F entry to a non-existent object (object number replaced by zeros).
     */
    public static function breakEmbeddedFileReference(string $pdf): string
    {
        $tampered = (string) preg_replace_callback(
            '#(/EF <<\n/F )(\d+)( 0 R)#',
            static fn (array $matches): string => $matches[1].str_repeat('0', strlen($matches[2])).$matches[3],
            $pdf
        );
        Assert::assertNotSame($pdf, $tampered, '/EF /F reference not found in PDF');

        return $tampered;
    }

    /**
     * Replaces every /EF dictionary by a reference to a non-existent object, padded to the same length.
     */
    public static function breakEmbeddedFileDictionary(string $pdf): string
    {
        $tampered = (string) preg_replace_callback(
            '#/EF <<\n/F \d+ 0 R\n/UF \d+ 0 R\n>>#',
            static fn (array $matches): string => str_pad('/EF 0 0 R', strlen($matches[0])),
            $pdf
        );
        Assert::assertNotSame($pdf, $tampered, '/EF dictionary not found in PDF');

        return $tampered;
    }

    /**
     * Appends an incremental update (new PDF revision) whose catalog is a NEW object built from the current one,
     * plus optional extra objects. The previous catalog stays in the file, referenced by the previous xref section.
     *
     * @param string   $pdf
     * @param callable $catalogTransform function (string $catalog, int[] $extraNumbers): string, receives the current catalog dictionary and the extra object numbers
     * @param string[] $extraObjects     raw object contents (dictionary, optionally followed by a stream)
     */
    public static function appendIncrementalUpdate(string $pdf, callable $catalogTransform, array $extraObjects = []): string
    {
        Assert::assertSame(1, preg_match('#startxref\n(\d+)\n%%EOF\n?$#', $pdf, $startxref), 'startxref not found');
        Assert::assertSame(1, preg_match('#trailer\n<<\n/Size (\d+)\n/Root (\d+) 0 R\n#', $pdf, $trailer), 'trailer not found');
        Assert::assertSame(1, preg_match('#\n'.$trailer[2].' 0 obj\n(.*?)\nendobj#s', $pdf, $catalog), 'catalog not found');

        $catalogNumber = (int) $trailer[1];
        $extraNumbers = [] === $extraObjects ? [] : range($catalogNumber + 1, $catalogNumber + count($extraObjects));
        $objects = [$catalogNumber => $catalogTransform($catalog[1], $extraNumbers)] + array_combine($extraNumbers, $extraObjects);

        $update = '';
        $entries = '';
        foreach ($objects as $number => $content) {
            $entries .= sprintf("%010d 00000 n \n", strlen($pdf.$update));
            $update .= sprintf("%d 0 obj\n%s\nendobj\n", $number, $content);
        }
        $xrefOffset = strlen($pdf.$update);

        return $pdf.$update
            ."xref\n0 1\n0000000000 65535 f \n".sprintf("%d %d\n", $catalogNumber, count($objects)).$entries
            .sprintf("trailer\n<<\n/Size %d\n/Root %d 0 R\n/Prev %d\n>>\n", $catalogNumber + count($objects), $catalogNumber, (int) $startxref[1])
            .sprintf("startxref\n%d\n%%%%EOF\n", $xrefOffset);
    }
}
