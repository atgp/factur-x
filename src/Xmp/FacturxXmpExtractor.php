<?php

namespace Atgp\FacturX\Xmp;

use Atgp\FacturX\Exceptions\XmpValidator\InvalidXmpException;
use Atgp\FacturX\Utils\XmlLoader;

/**
 * Extracts the Factur-X extension schema properties (Factur-X 1.10 §6.3.1) from an XMP packet.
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

    private const RDF_NAMESPACE_URI = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#';

    /**
     * Returns the Factur-X properties of an XMP, or null when it has none.
     *
     * @throws InvalidXmpException
     */
    public function extract(string $xmp): ?FacturxXmpProperties
    {
        $nodes = $this->loadProperties($xmp);

        // The properties are recognised by the Factur-X namespace URI, whatever their prefix.
        // Failing that, by the "fx" prefix, whatever its namespace URI:
        //  a wrong URI is then reported as such, not as missing properties.
        $facturxNode =
            $this->findFirst($nodes, static fn (\DOMNode $node): bool => self::NAMESPACE_URI === $node->namespaceURI)
            ?? $this->findFirst($nodes, static fn (\DOMNode $node): bool => self::PREFIX === $node->prefix);
        if (null === $facturxNode) {
            return null;
        }

        $namespaceUri = (string) $facturxNode->namespaceURI;
        $values = $this->readValues($nodes, $namespaceUri);

        return new FacturxXmpProperties(
            (string) $facturxNode->prefix,
            $namespaceUri,
            $values[self::PROPERTY_DOCUMENT_TYPE] ?? null,
            $values[self::PROPERTY_DOCUMENT_FILENAME] ?? null,
            $values[self::PROPERTY_VERSION] ?? null,
            $values[self::PROPERTY_CONFORMANCE_LEVEL] ?? null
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
            $this->loadProperties($xmp),
            static fn (\DOMNode $node): bool => in_array($node->namespaceURI, self::LEGACY_ZUGFERD_NAMESPACE_URIS, true)
        );
    }

    /**
     * Returns the properties of the XMP packet, in document order:
     * the child elements and the attributes of every rdf:Description.
     *
     * @throws InvalidXmpException
     * @return \DOMNode[]
     */
    private function loadProperties(string $xmp): array
    {
        if (null === $document = XmlLoader::load($xmp)) {
            throw new InvalidXmpException('XMP metadata is not well-formed XML.');
        }
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('rdf', self::RDF_NAMESPACE_URI);

        return iterator_to_array($xpath->query('//rdf:Description/* | //rdf:Description/@*'));
    }

    /**
     * Returns the trimmed values of the properties of a namespace, indexed by property name.
     *
     * @param \DOMNode[] $nodes
     *
     * @return array<string, string>
     */
    private function readValues(array $nodes, string $namespaceUri): array
    {
        $elementValues = [];
        $attributeValues = [];
        foreach ($nodes as $node) {
            if ($namespaceUri !== $node->namespaceURI) {
                continue;
            }
            // A property is serialized either as a child element or as an attribute of rdf:Description
            // the first occurrence of each form is kept
            if ($node instanceof \DOMElement) {
                $elementValues[$node->localName] ??= trim($node->textContent);
            } else {
                $attributeValues[$node->localName] ??= trim($node->textContent);
            }
        }

        // For a property present in both forms, the element value is kept
        return $elementValues + $attributeValues;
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
