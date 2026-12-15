<?php

namespace Atgp\FacturX\Utils;

/**
 * Loads an XML string into a DOMDocument without emitting libxml warnings.
 */
class XmlLoader
{
    /**
     * Returns the loaded document, or null if the XML is empty or not well-formed.
     * The libxml internal errors setting is restored after loading.
     */
    public static function load(string $xml): ?\DOMDocument
    {
        // DOMDocument::loadXML('') throws a ValueError on PHP 8+
        if ('' === trim($xml)) {
            return null;
        }

        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($xml, \LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $loaded ? $document : null;
    }
}
