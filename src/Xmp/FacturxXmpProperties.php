<?php

namespace Atgp\FacturX\Xmp;

/**
 * Factur-X extension schema properties read from an XMP packet (raw values, not validated).
 */
class FacturxXmpProperties
{
    private string $prefix;
    private string $namespaceUri;
    private ?string $documentType;
    private ?string $documentFileName;
    private ?string $version;
    private ?string $conformanceLevel;

    public function __construct(
        string $prefix,
        string $namespaceUri,
        ?string $documentType,
        ?string $documentFileName,
        ?string $version,
        ?string $conformanceLevel
    ) {
        $this->prefix = $prefix;
        $this->namespaceUri = $namespaceUri;
        $this->documentType = $documentType;
        $this->documentFileName = $documentFileName;
        $this->version = $version;
        $this->conformanceLevel = $conformanceLevel;
    }

    public function getPrefix(): string
    {
        return $this->prefix;
    }

    public function getNamespaceUri(): string
    {
        return $this->namespaceUri;
    }

    public function getDocumentType(): ?string
    {
        return $this->documentType;
    }

    public function getDocumentFileName(): ?string
    {
        return $this->documentFileName;
    }

    public function getVersion(): ?string
    {
        return $this->version;
    }

    public function getConformanceLevel(): ?string
    {
        return $this->conformanceLevel;
    }
}
