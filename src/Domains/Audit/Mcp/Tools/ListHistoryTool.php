<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Domains\Audit\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Keen\Audit\History;
use RefactorCircus\Keen\Domains\Audit\Mcp\Requests\ListHistoryMcpRequest;
use RefactorCircus\Keystone\Mcp\McpHooks;
use RefactorCircus\Keystone\Mcp\Tool;
use RefactorCircus\Keystone\Packages\Package;
use Throwable;

/**
 * One package's audit history, newest first, which Keen adds to that
 * package's MCP server as `list-{key}-history-tool`.
 *
 * The tool belongs to the package whose history it serves, not to Keen,
 * whose namespace it lives in: its request, its description callbacks and
 * `package()` all answer for that package.
 */
final class ListHistoryTool extends Tool
{
    public function __construct(private readonly Package $history) {}

    public function name(): string
    {
        return 'list-'.$this->history->key.'-history-tool';
    }

    /**
     * The first non-null answer of the `McpHooks::description()` callbacks,
     * asked with the history's package, else the declared description. A
     * throwing callback is reported and the declared description kept.
     */
    public function description(): string
    {
        try {
            $description = app(McpHooks::class)->descriptionFor($this, $this->history);
        } catch (Throwable $exception) {
            report($exception);

            $description = null;
        }

        return $description ?? "List {$this->history->label}'s audit history, newest first: who did what, through which surface, and which fields changed. "
            ."Pass subject_type and subject_id for one record's history. Cursor paginated.";
    }

    public function handle(ListHistoryMcpRequest $request): Response|ResponseFactory
    {
        return $request->forPackage($this->history)->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'subject_type' => $schema->string()->description('Morph type of the record whose history to list, with subject_id.'),
            'subject_id' => $schema->string()->description('Key of the record whose history to list, with subject_type.'),
            'action' => $schema->string()->description('Only entries of this action, such as product.updated.'),
        ] + History::pagination()->schema($schema);
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'data' => $schema->array()->items($schema->object([
                'id' => $schema->union(['integer', 'string'])->required(),
                'source' => $schema->string()->description('The package that recorded it.')->required(),
                'action' => $schema->string()->required(),
                'surface' => $schema->string()->required(),
                'actor' => $schema->object([
                    'id' => $schema->string()->required(),
                    'label' => $schema->string()->nullable()->required(),
                ])->nullable()->required(),
                'subject' => $schema->object([
                    'type' => $schema->string()->required(),
                    'id' => $schema->string()->nullable()->required(),
                    'label' => $schema->string()->nullable()->required(),
                ])->nullable()->required(),
                'changes' => $schema->object()->description('field => [old, new].')->required(),
                'context' => $schema->object()->required(),
                'created_at' => $schema->string()->required(),
            ]))->required(),
            'next_cursor' => $schema->string()->nullable()->description('Pass as cursor for the next page; null on the last.')->required(),
        ];
    }

    /**
     * The package whose history this tool serves.
     */
    protected function package(): Package
    {
        return $this->history;
    }
}
