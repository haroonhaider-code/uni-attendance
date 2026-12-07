<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown by LeaveController::adjustUsed() when consuming balance days
 * would push `used` past `entitled` (Round 3, Technical P1 - the
 * entitled-cap re-check after locking). Callers (approve/update) catch
 * it and show a friendly "balance exhausted" error; the surrounding
 * transaction rolls back, so no half-applied decision survives.
 */
class BalanceExhaustedException extends RuntimeException
{
}
