<?php

declare(strict_types=1);

namespace EugeneErg\AndroidResourcesFormatterIcuI18nTranslator\Exceptions;

use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use RuntimeException;
use Throwable;

/**
 * A resource file that cannot be read, or a message that has no Android form.
 */
final class AndroidResourceException extends RuntimeException implements TranslatorExceptionInterface
{
    public static function forKey(string $key, Throwable $reason): self
    {
        return new self("\"{$key}\": {$reason->getMessage()}", 0, $reason);
    }
}
