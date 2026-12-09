<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Audit\Contracts;

use RefactorCircus\Keen\Audit\Data\AuditFilter;
use RefactorCircus\Keen\Audit\Data\AuditPage;

/**
 * Read access to the audit log.
 *
 * Keen binds its own `KeenAuditTrail`; bind `NullAuditTrail` in its place to
 * switch reading off, which hides every package's history.
 */
interface AuditTrail
{
    /**
     * Whether an audit log is installed and recording. Cheap: it never
     * touches the database.
     */
    public function available(): bool;

    /**
     * The entries matching the filter, newest first.
     */
    public function entries(AuditFilter $filter): AuditPage;
}
