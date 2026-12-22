<?php

namespace Atgp\FacturX\Utils;

use Atgp\FacturX\Utils\Exception\ProfileResolutionException;

class ProfileHandler
{
    public const PROFILE_FACTURX_MINIMUM = 'minimum';
    public const PROFILE_FACTURX_BASICWL = 'basicwl';
    public const PROFILE_FACTURX_BASIC = 'basic';
    public const PROFILE_FACTURX_EN16931 = 'en16931';
    public const PROFILE_FACTURX_EXTENDED = 'extended';
    public const PROFILE_ZUGFERD = 'zugferd';

    public const PROFILES = [
        self::PROFILE_FACTURX_MINIMUM,
        self::PROFILE_FACTURX_BASICWL,
        self::PROFILE_FACTURX_BASIC,
        self::PROFILE_FACTURX_EN16931,
        self::PROFILE_FACTURX_EXTENDED,
        self::PROFILE_ZUGFERD,
    ];

    /**
     * Factur-X profile => XMP fx:ConformanceLevel value (Factur-X 1.10 §6.3.1).
     */
    public const XMP_CONFORMANCE_LEVELS = [
        self::PROFILE_FACTURX_MINIMUM => 'MINIMUM',
        self::PROFILE_FACTURX_BASICWL => 'BASIC WL',
        self::PROFILE_FACTURX_BASIC => 'BASIC',
        self::PROFILE_FACTURX_EN16931 => 'EN 16931',
        self::PROFILE_FACTURX_EXTENDED => 'EXTENDED',
    ];

    /**
     * @throws ProfileResolutionException
     */
    public static function get(\DOMDocument $document): string
    {
        $xpath = XmlNamespaceHandler::createXPath($document);
        $elements = $xpath->query('//rsm:ExchangedDocumentContext/ram:GuidelineSpecifiedDocumentContextParameter/ram:ID');
        if (false === $elements || 0 === $elements->length) {
            throw new ProfileResolutionException(
                'This XML is not a Factur-X XML because it misses the XML '.
                'tag ExchangedDocumentContext/GuidelineSpecifiedDocumentContextParameter/ram:ID.');
        }
        $doc_id = $elements->item(0)->nodeValue;
        $doc_id_exploded = explode(':', $doc_id);
        $profile = end($doc_id_exploded);
        if (!static::has(strtolower($profile))) {
            $profile = $doc_id_exploded[count($doc_id_exploded) - 2] ?? '';
        }
        if (!static::has(strtolower($profile))) {
            throw new ProfileResolutionException('Invalid Factur-X URN : '.$doc_id);
        }

        return $profile;
    }

    public static function has(string $profile): bool
    {
        return in_array($profile, static::PROFILES);
    }
}
