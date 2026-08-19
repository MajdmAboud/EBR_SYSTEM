<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Raised by ElectronicSignatureService when a contextual signature for the same
 * operation already exists (service-level check or the database unique
 * constraint). Callers that treat signing as best-effort may catch it; callers
 * that require a fresh signature should surface it as a validation error.
 */
class DuplicateSignatureException extends RuntimeException {}
