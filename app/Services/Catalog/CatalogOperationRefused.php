<?php

namespace App\Services\Catalog;

use RuntimeException;

/**
 * A catalog operation refused for a business reason. Carries Arabic messages
 * keyed by form field, ready to show (back()->withErrors($e->errors)). Never
 * carries database or internal exception details.
 */
class CatalogOperationRefused extends RuntimeException
{
    /**
     * @param  array<string, string>  $errors  field => message
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct((string) reset($errors));
    }

    public static function because(string $field, string $message): self
    {
        return new self([$field => $message]);
    }

    public static function notAuthorized(): self
    {
        return self::because('catalog', 'لم تعد لديك صلاحية إدارة الخدمات.');
    }
}
