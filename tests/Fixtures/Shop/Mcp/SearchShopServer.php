<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Tests\Fixtures\Shop\Mcp;

use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\ToolSearch;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Mcp\Tools\PingShopTool;
use RefactorCircus\Keystone\Mcp\Server;

/**
 * A Shop server shaped as most of the suite's are: its tools sit behind
 * tool search, where it adds Keen's history tool from `createContext()`.
 */
#[Name('Shop Search')]
#[Version('1.0.0')]
#[Instructions('Search the Shop\'s tools.')]
final class SearchShopServer extends Server
{
    /**
     * @var array<int, class-string<Tool>>
     */
    public const array TOOLS = [
        PingShopTool::class,
    ];

    /**
     * @var array<int|string, Tool|class-string<Tool>|array<int, Tool|class-string<Tool>>>
     */
    protected array $tools = [ToolSearch::class => self::TOOLS];

    /**
     * Offer Keen's history tool while the Shop serves it, decided again on
     * every context the server builds.
     */
    public function createContext(): ServerContext
    {
        $this->tools = [ToolSearch::class => [...self::TOOLS, ...Keen::historyTools('shop')]];

        return parent::createContext();
    }
}
