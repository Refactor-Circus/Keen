<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Tests\Fixtures\Shop\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Keystone\Mcp\Tool;

/**
 * The one tool the Shop declares, so its servers serve something of their
 * own next to the history tool Keen adds.
 */
#[Description('Answer pong, to check the Shop server is reachable.')]
final class PingShopTool extends Tool
{
    public function handle(): ResponseFactory
    {
        return Response::structured(['pong' => true]);
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'pong' => $schema->boolean()->required(),
        ];
    }
}
