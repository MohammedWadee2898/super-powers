<?php

namespace App\Support\Ledger;

use Illuminate\Validation\ValidationException;

/**
 * A bank reference already recorded on another payment: an ordinary
 * validation error on `reference_number` everywhere, which API v2 also
 * names with the stable code `reference_duplicate`.
 */
class DuplicateReferenceException extends ValidationException {}
