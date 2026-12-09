<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Audit;

use RefactorCircus\Keen\Audit\Contracts\AuditTrail;
use RefactorCircus\Keen\Audit\Data\AuditFilter;
use RefactorCircus\Keen\Audit\Data\AuditPage;

/**
 * An audit trail that is never available and always empty. Keen does not
 * bind it: bind it in place of Keen's own to switch reading the log off.
 */
final class NullAuditTrail implements AuditTrail
{
    public function available(): bool
    {
        return false;
    }

    public function entries(AuditFilter $filter): AuditPage
    {
        return new AuditPage;
    }
}
