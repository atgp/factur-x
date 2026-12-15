<?php

namespace Atgp\FacturX\Xmp;

use Atgp\FacturX\Exceptions\XmpValidator\InvalidXmpException;
use Atgp\FacturX\Utils\XmlLoader;

/**
 * Extracts the Factur-X extension schema properties (Factur-X 1.10 §6.3.1) from an XMP packet.
 *
 * Properties are read whether they are serialized as child elements or as attributes of rdf:Description.
 * This class does not validate values: it only extracts them.
 */
class FacturxXmpExtractor
{
    public const NAMESPACE_URI = 'urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0#';
    public const PREFIX = 'fx';
    public const ZUGFERD1_NAMESPACE_URI = 'urn:ferd:pdfa:CrossIndustryDocument:invoice:1p0#';
    // Legacy ZUGFeRD 2.0 extension schema (Factur-X 1.10 §6.3.2), prefix "zf"
    public const ZUGFERD2_NAMESPACE_URI = 'urn:zugferd:pdfa:CrossIndustryDocument:invoice:1p0#';
    public const LEGACY_ZUGFERD_NAMESPACE_URIS = [self::ZUGFERD1_NAMESPACE_URI, self::ZUGFERD2_NAMESPACE_URI];

    public const PROPERTY_DOCUMENT_TYPE = 'DocumentType';
    public const PROPERTY_DOCUMENT_FILENAME = 'DocumentFileName';
    public const PROPERTY_VERSION = 'Version';
    public const PROPERTY_CONFORMANCE_LEVEL = 'ConformanceLevel';

    /**
     * Locates the Factur-X properties by the exact namespace URI first, then by the "fx" prefix
     * (to report a wrong URI precisely). Returns null when neither is found.
     *
     * @throws InvalidXmpException
     */
    public function extract(string $xmp): ?FacturxXmpProperties
    {
        $nodes = $this->loadNodes($xmp);
        $anchor = $this->findFirst($nodes, static fn (\DOMNode $node): bool => self::NAMESPACE_URI === $node->namespaceURI)
            ?? $this->findFirst($nodes, static fn (\DOMNode $node): bool => self::PREFIX === $node->prefix);
        if (null === $anchor) {
            return null;
        }

        $namespaceUri = (string) $anchor->namespaceURI;

        return new FacturxXmpProperties(
            (string) $anchor->prefix,
            $namespaceUri,
            $this->readProperty($nodes, $namespaceUri, self::PROPERTY_DOCUMENT_TYPE),
            $this->readProperty($nodes, $namespaceUri, self::PROPERTY_DOCUMENT_FILENAME),
            $this->readProperty($nodes, $namespaceUri, self::PROPERTY_VERSION),
            $this->readProperty($nodes, $namespaceUri, self::PROPERTY_CONFORMANCE_LEVEL)
        );
    }

    /**
     * Tells whether the XMP packet uses a legacy ZUGFeRD (1.0 or 2.0) extension schema namespace.
     *
     * @throws InvalidXmpException
     */
    public function isLegacyZugferd(string $xmp): bool
    {
        return null !== $this->findFirst(
            $this->loadNodes($xmp),
            static fn (\DOMNode $node): bool => in_array($node->namespaceURI, self::LEGACY_ZUGFERD_NAMESPACE_URIS, true)
        );
    }

    /**
     * Returns every element and attribute of the XMP packet, in document order.
     *
     * @throws InvalidXmpException
     * @return \DOMNode[]
     */
    private function loadNodes(string $xmp): array
    {
        if (null === $document = XmlLoader::load($xmp)) {
            throw new InvalidXmpException('XMP metadata is not well-formed XML.');
        }
        $nodes = (new \DOMXPath($document))->query('//*|//@*');

        return false === $nodes ? [] : iterator_to_array($nodes);
    }

    /**
     * Reads a property from a child element first, then from an rdf:Description attribute.
     *
     * @param \DOMNode[] $nodes
     */
    private function readProperty(array $nodes, string $namespaceUri, string $name): ?string
    {
        $matches = static fn (\DOMNode $node): bool => $namespaceUri === $node->namespaceURI && $name === $node->localName;
        $node = $this->findFirst($nodes, static fn (\DOMNode $node): bool => $node instanceof \DOMElement && $matches($node))
            ?? $this->findFirst($nodes, static fn (\DOMNode $node): bool => $node instanceof \DOMAttr && $matches($node));

        return null === $node ? null : trim($node->textContent);
    }

    /**
     * @param \DOMNode[]               $nodes
     * @param callable(\DOMNode): bool $predicate
     */
    private function findFirst(array $nodes, callable $predicate): ?\DOMNode
    {
        foreach ($nodes as $node) {
            if ($predicate($node)) {
                return $node;
            }
        }

        return null;
    }
}
