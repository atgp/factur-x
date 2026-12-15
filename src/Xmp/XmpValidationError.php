<?php

namespace Atgp\FacturX\Xmp;

/**
 * XMP validation issue: the Factur-X rule code (e.g. BR-HYBRID-04), a human readable message
 * and its level (fatal error or warning, as defined by the Factur-X business rules).
 */
class XmpValidationError
{
    public const LEVEL_FATAL = 'fatal';
    public const LEVEL_WARNING = 'warning';

    private string $rule;
    private string $message;
    private string $level;

    public function __construct(string $rule, string $message, string $level = self::LEVEL_FATAL)
    {
        $this->rule = $rule;
        $this->message = $message;
        $this->level = $level;
    }

    public function __toString(): string
    {
        return sprintf('[%s] %s', $this->rule, $this->message);
    }

    public function getRule(): string
    {
        return $this->rule;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getLevel(): string
    {
        return $this->level;
    }
}
