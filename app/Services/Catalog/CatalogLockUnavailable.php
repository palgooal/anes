<?php

namespace App\Services\Catalog;

use RuntimeException;

/**
 * The permanent lock row catalog_locks.services is missing. Creating and
 * reordering services stop rather than run without serialisation (REV-TD-01).
 */
class CatalogLockUnavailable extends RuntimeException {}
