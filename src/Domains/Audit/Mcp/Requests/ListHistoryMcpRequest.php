<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Domains\Audit\Mcp\Requests;

use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Keen\Audit\Data\AuditEntry;
use RefactorCircus\Keen\Audit\History;
use RefactorCircus\Keen\Keen;
use RefactorCircus\Keystone\Mcp\Requests\Request;

/**
 * A package's audit entries, newest first, cursor paginated, as structured
 * `{data, next_cursor}`. The history tool names the package through
 * `forPackage()`; Keen serves the tool for every package but itself.
 */
final class ListHistoryMcpRequest extends Request
{
    protected function authorize(): bool
    {
        return app(History::class)->allows($this->package(), $this->user(), $this->all());
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return History::rules();
    }

    protected function handle(array $validated): Response|ResponseFactory
    {
        $history = app(History::class);

        if (! $history->available()) {
            return Response::error('No audit log is available.');
        }

        if (! app(Keen::class)->audits($this->package())) {
            return Response::error('Auditing is turned off for this package.');
        }

        $page = $history->page($this->package(), $validated);

        return $this->structuredCollection(
            array_map(fn (AuditEntry $entry): array => $entry->toArray(), $page->entries),
            ['next_cursor' => $page->nextCursor],
        );
    }
}
