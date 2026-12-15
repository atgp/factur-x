<?php

namespace Atgp\FacturX\Exceptions\XmpValidator;

use Atgp\FacturX\Xmp\XmpValidationError;

class XmpValidationFailureException extends \RuntimeException implements XmpValidatorExceptionInterface
{
    /**
     * @var XmpValidationError[]
     */
    private array $errors;

    /**
     * @param XmpValidationError[] $errors
     */
    public function __construct(array $errors, int $code = 0, ?\Throwable $previous = null)
    {
        $this->errors = $errors;
        parent::__construct('XMP metadata invalid : '.implode(\PHP_EOL, array_map('strval', $errors)), $code, $previous);
    }

    /**
     * @return XmpValidationError[]
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
