<?php

namespace Atgp\FacturX\Xmp;

/**
 * XMP validation issue: the Factur-X rule code (e.g. BR-HYBRID-04) and a human readable message.
 * Whether it is a fatal error or a warning is told by the list it comes from (see XmpValidator).
 */
class XmpValidationError
{
    private string $rule;
    private string $message;

    public function __construct(string $rule, string $message)
    {
        $this->rule = $rule;
        $this->message = $message;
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
}
