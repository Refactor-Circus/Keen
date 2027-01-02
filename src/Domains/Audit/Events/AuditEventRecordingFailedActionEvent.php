<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Domains\Audit\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keen\Domains\Audit\Data\RecordAuditEventData;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `RecordAuditEventAction` threw after it announced
 * `AuditEventRecordingActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class AuditEventRecordingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public RecordAuditEventData $data,
    ) {}
}
