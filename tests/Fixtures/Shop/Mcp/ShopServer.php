<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Tests\Fixtures\Shop\Mcp;

use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Server\Tool;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Mcp\Tools\PingShopTool;
use RefactorCircus\Keystone\Mcp\Server;

/**
 * The Shop's MCP server. It adds Keen's `list-shop-history-tool` next to its
 * declared tools from `createContext()`, as a package opts in.
 */
#[Name('Shop')]
#[Version('1.0.0')]
#[Instructions('Manage the Shop.')]
final class ShopServer extends Server
{
    /**
     * @var array<int, class-string<Tool>>
     */
    public const array TOOLS = [
        PingShopTool::class,
    ];

    /**
     * @var array<int, class-string<Tool>|Tool>
     */
    protected array $tools = self::TOOLS;

    /**
     * Offer Keen's history tool while the Shop serves it, decided again on
     * every context the server builds.
     */
    public function createContext(): ServerContext
    {
        $this->tools = [...self::TOOLS, ...Keen::historyTools('shop')];

        return parent::createContext();
    }
}
