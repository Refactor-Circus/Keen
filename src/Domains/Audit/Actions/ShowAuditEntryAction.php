<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Domains\Audit\Actions;

use RefactorCircus\Keen\Domains\Audit\Events\AuditEntryShowingActionEvent;
use RefactorCircus\Keen\Domains\Audit\Events\AuditEntryShowingFailedActionEvent;
use RefactorCircus\Keen\Domains\Audit\Events\AuditEntryShownActionEvent;
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

final class ShowAuditEntryAction extends Action
{
    protected function handle(AuditEntryModel $entry): AuditEntryModel
    {
        AuditEntryShowingActionEvent::dispatch($entry);

        try {
            $entry->loadMissing(['actor']);
        } catch (Throwable $exception) {
            AuditEntryShowingFailedActionEvent::dispatch($exception, $entry);

            throw $exception;
        }

        AuditEntryShownActionEvent::dispatch($entry);

        return $entry;
    }
}
