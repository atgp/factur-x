<?php

namespace Atgp\FacturX\Tests\Unit\Xmp;

use Atgp\FacturX\Xmp\FacturxXmpExtractor;

/**
 * Builds XMP packets holding Factur-X extension schema properties for tests.
 */
class XmpFixtureBuilder
{
    public const DEFAULT_PROPERTIES = [
        'DocumentType' => 'INVOICE',
        'DocumentFileName' => 'factur-x.xml',
        'Version' => '1.0',
        'ConformanceLevel' => 'MINIMUM',
    ];

    /**
     * @param array<string, string|null> $overrides     property name => value (null removes the property)
     * @param string                     $prefix        namespace prefix used for the properties
     * @param string                     $namespaceUri  namespace URI bound to the prefix
     * @param bool                       $attributeForm serialize properties as rdf:Description attributes instead of child elements
     */
    public static function build(
        array $overrides = [],
        string $prefix = FacturxXmpExtractor::PREFIX,
        string $namespaceUri = FacturxXmpExtractor::NAMESPACE_URI,
        bool $attributeForm = false
    ): string {
        $properties = array_filter(
            array_merge(self::DEFAULT_PROPERTIES, $overrides),
            static fn (?string $value): bool => null !== $value
        );

        $attributes = '';
        $children = '';
        foreach ($properties as $name => $value) {
            $escaped = htmlspecialchars($value, \ENT_XML1 | \ENT_QUOTES);
            if ($attributeForm) {
                $attributes .= sprintf(' %s:%s="%s"', $prefix, $name, $escaped);
            } else {
                $children .= sprintf('<%1$s:%2$s>%3$s</%1$s:%2$s>', $prefix, $name, $escaped);
            }
        }

        return self::wrap(sprintf(
            '<rdf:Description rdf:about="" xmlns:%s="%s"%s>%s</rdf:Description>',
            $prefix,
            htmlspecialchars($namespaceUri, \ENT_XML1 | \ENT_QUOTES),
            $attributes,
            $children
        ));
    }

    /**
     * Builds an XMP packet without any Factur-X property (only Dublin Core).
     */
    public static function buildWithoutFacturx(): string
    {
        return self::wrap(
            '<rdf:Description rdf:about="" xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:format>application/pdf</dc:format></rdf:Description>'
        );
    }

    private static function wrap(string $descriptions): string
    {
        return '<?xpacket begin="" id="W5M0MpCehiHzreSzNTczkc9d"?>'
            .'<x:xmpmeta xmlns:x="adobe:ns:meta/">'
            .'<rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
            .$descriptions
            .'</rdf:RDF>'
            .'</x:xmpmeta>'
            .'<?xpacket end="w"?>';
    }
}
