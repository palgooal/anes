<?php

namespace App\Http\Controllers\Staff\Catalog;

/**
 * Arabic messages for a catalog operation that could not be completed. Neither
 * names a table, a query or an exception.
 */
final class CatalogFailureMessages
{
    /** SVC-ERR-16. */
    public const SAVE_FAILED = 'تعذّر حفظ العملية، حاول مرة أخرى.';

    /** The catalog lock row is missing (REV-TD-01): retrying does not help. */
    public const CATALOG_NOT_READY = 'تعذّر تنفيذ العملية لأن إعداد الكتالوج غير مكتمل، ولم يُحفظ أي تغيير. أبلغ مسؤول النظام.';
}
