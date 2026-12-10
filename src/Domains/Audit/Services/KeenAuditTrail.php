<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Domains\Audit\Services;

use RefactorCircus\Keen\Audit\Contracts\AuditTrail;
use RefactorCircus\Keen\Audit\Data\AuditFilter;
use RefactorCircus\Keen\Audit\Data\AuditPage;
use RefactorCircus\Keen\Domains\Audit\Actions\ListAuditEntriesAction;
use RefactorCircus\Keen\Domains\Audit\Data\ListAuditEntriesData;
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;

/**
 * The audit trail every package reads its history through.
 */
final readonly class KeenAuditTrail implements AuditTrail
{
    public function __construct(private ListAuditEntriesAction $entries) {}

    /**
     * Always: Keen is installed. Asked on every history request and every
     * MCP tool listing, so it never touches the schema or the database.
     */
    public function available(): bool
    {
        return true;
    }

    public function entries(AuditFilter $filter): AuditPage
    {
        $page = $this->entries->execute(new ListAuditEntriesData(
            source: $filter->source,
            action: $filter->action,
            subjectType: $filter->subjectType,
            subjectId: $filter->subjectId,
            actorId: $filter->actorId,
            scopeType: $filter->scopeType,
            scopeId: $filter->scopeId,
            perPage: $filter->limit,
            cursor: $filter->cursor,
        ));

        return new AuditPage(
            array_values(array_map(fn (AuditEntryModel $entry) => $entry->toAuditEntry(), $page->items())),
            $page->nextCursor()?->encode(),
        );
    }
}
