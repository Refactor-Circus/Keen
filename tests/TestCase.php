<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Server\McpServiceProvider;
use Laravel\Passport\PassportServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use RefactorCircus\Keen\KeenServiceProvider;
use RefactorCircus\Keen\Tests\Fixtures\Billing\BillingServiceProvider;
use RefactorCircus\Keen\Tests\Fixtures\Shop\ShopServiceProvider;
use RuntimeException;

abstract class TestCase extends Orchestra
{
    /**
     * The RSA key pair Passport signs and checks access tokens with, made
     * once per process (`passport:keys` writes one to storage/).
     *
     * @var array{private: string, public: string}|null
     */
    private static ?array $passportKeys = null;

    /**
     * Keen with Passport, whose `auth:api` guards its JSON API and MCP route
     * by default, and laravel/mcp, between two other packages of the suite:
     * Billing registers before Keen, Shop after. laravel/mcp is suggest-only,
     * so its provider is left out where it is not installed (the CI lane
     * that runs `BootWithoutMcpTest` removes it).
     *
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            PassportServiceProvider::class,
            ...(class_exists(McpServiceProvider::class) ? [McpServiceProvider::class] : []),
            BillingServiceProvider::class,
            KeenServiceProvider::class,
            ShopServiceProvider::class,
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    /**
     * Sign the user in as a host's browser is: to the session and, through
     * the Passport cookie Atrium's page sets, to the API's `api` guard
     * (`auth:api`). A named guard signs in to that guard alone.
     *
     * @param  string|null  $guard
     */
    public function be(Authenticatable $user, $guard = null): static
    {
        parent::be($user, $guard);

        if ($guard === null) {
            $this->app?->make(AuthFactory::class)->guard('api')->setUser($user);
        }

        return $this;
    }

    protected function defineEnvironment($app): void
    {
        if (method_exists($this, 'usePublishScratchPaths')) {
            $this->usePublishScratchPaths($app);
        }

        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('database.default', 'testing');
        // The Shop fixture stands for a public package: its authorization is
        // off and its routes have no authentication middleware, so only
        // History itself keeps guests out. It serves its history route and
        // tool.
        $app['config']->set('shop', [
            'routes' => ['enabled' => true, 'prefix' => 'shop', 'middleware' => ['api']],
            'authorization' => ['enabled' => false],
            'keen' => ['history' => ['routes' => true, 'mcp' => true]],
        ]);
        // The Billing fixture runs its routes behind other middleware than
        // the Shop's, serves its history route only, and keeps its auditing
        // off, so no listing names it.
        $app['config']->set('billing', [
            'routes' => ['enabled' => true, 'prefix' => 'billing', 'middleware' => ['api', 'auth:api']],
            'audit' => ['enabled' => false],
            'keen' => ['history' => ['routes' => true]],
        ]);

        // Passport's install: the API's `auth:api` guard on the `passport`
        // driver, and the keys `passport:keys` would write.
        $keys = self::passportKeys();

        $app['config']->set('auth.guards.api', ['driver' => 'passport', 'provider' => 'users']);
        $app['config']->set('passport.private_key', $keys['private']);
        $app['config']->set('passport.public_key', $keys['public']);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadLaravelMigrations();
        $this->loadMigrationsFrom(dirname(__DIR__).'/database/migrations');
        $this->loadMigrationsFrom(__DIR__.'/Fixtures/migrations');
    }

    /**
     * @return array{private: string, public: string}
     */
    private static function passportKeys(): array
    {
        if (self::$passportKeys !== null) {
            return self::$passportKeys;
        }

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $details = $key === false ? false : openssl_pkey_get_details($key);

        if ($key === false || $details === false || ! openssl_pkey_export($key, $private) || ! is_string($private) || ! is_string($details['key'] ?? null)) {
            throw new RuntimeException('Could not make an RSA key pair for Passport: '.openssl_error_string());
        }

        return self::$passportKeys = ['private' => $private, 'public' => $details['key']];
    }
}
