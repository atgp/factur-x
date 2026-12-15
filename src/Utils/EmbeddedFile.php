<?php

namespace Atgp\FacturX\Utils;

/**
 * File embedded in a PDF (Filespec /F name and decoded /EF /F stream content).
 */
class EmbeddedFile
{
    private string $filename;
    private ?string $content;

    /**
     * @param string|null $content null when the embedded stream is not readable
     */
    public function __construct(string $filename, ?string $content)
    {
        $this->filename = $filename;
        $this->content = $content;
    }

    public function getFilename(): string
    {
        return $this->filename;
    }

    public function getContent(): ?string
    {
        return $this->content;
    }
}
