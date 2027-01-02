<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use RefactorCircus\Keen\Audit\Contracts\AuditTrail;
use RefactorCircus\Keen\Audit\History;
use RefactorCircus\Keen\Audit\HistoryRules;
use RefactorCircus\Keen\Audit\NullAuditTrail;
use RefactorCircus\Keen\Domains\Audit\Services\KeenAuditTrail;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keen\Keen as KeenService;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Models\ProductModel;
use RefactorCircus\Keystone\Exceptions\UnknownPackageException;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Testing\FakePermissions;

/**
 * A package registered for one test, its authorization on or off through
 * its own `ledger.authorization.enabled` config key.
 */
function ledger(bool $authorizes = true): Package
{
    config()->set('ledger.authorization.enabled', $authorizes);

    $registry = app(PackageRegistry::class);

    return $registry->find('ledger') ?? $registry->register(Package::make('ledger', 'RefactorCircus\\Keen\\Tests\\Fixtures\\Ledger')->label('Ledger'));
}

/**
 * @param  array<string, mixed>  $input
 */
function historyAllows(Package $package, ?User $user, array $input = []): bool
{
    return app(History::class)->allows($package, $user, $input);
}

/**
 * The input that names one product's history.
 *
 * @return array{subject_type: string, subject_id: string}
 */
function productHistory(ProductModel|int $product): array
{
    return ['subject_type' => ProductModel::class, 'subject_id' => (string) ($product instanceof ProductModel ? $product->id : $product)];
}

/**
 * Register a policy for products that answers `view` and `viewAny` as given.
 */
function productPolicy(bool $view, bool $viewAny): void
{
    $policy = new class($view, $viewAny)
    {
        public function __construct(private readonly bool $view, private readonly bool $viewAny) {}

        public function view(User $user, ProductModel $product): bool
        {
            return $this->view;
        }

        public function viewAny(User $user): bool
        {
            return $this->viewAny;
        }
    };

    app()->instance($policy::class, $policy);
    Gate::policy(ProductModel::class, $policy::class);
}

/**
 * Define the history Gate ability (`viewAuditLog` unless named otherwise),
 * answering as given, and collect the arguments it is asked with.
 *
 * @param  list<mixed>  $asked
 */
function historyAbility(bool $answer, array &$asked = [], string $name = History::ABILITY): void
{
    Gate::define($name, function (User $user, mixed ...$arguments) use ($answer, &$asked): bool {
        $asked[] = $arguments;

        return $answer;
    });
}

describe('Keen::audits()', function (): void {
    it('is true while the package audits and the trail is available', function (): void {
        expect(Keen::audits('shop'))->toBeTrue()
            ->and(Keen::audits(app(PackageRegistry::class)->get('shop')))->toBeTrue();
    });

    it('is false while the package turns its auditing off', function (mixed $off): void {
        config()->set('shop.audit.enabled', $off);

        expect(Keen::audits('shop'))->toBeFalse();
    })->with([false, 'false', '0']);

    it('is false while the bound trail is not available', function (): void {
        app()->instance(AuditTrail::class, new NullAuditTrail);

        expect(Keen::audits('shop'))->toBeFalse();
    });

    it('answers mayAudit() from the config without Pennant', function (): void {
        expect(Keen::mayAudit('shop'))->toBeTrue();

        config()->set('shop.audit.enabled', false);

        expect(Keen::mayAudit('shop'))->toBeFalse();

        app(PackageRegistry::class)->get('shop')->feature('keen', config: 'audit.enabled', default: true, everyone: true);

        expect(Keen::mayAudit('shop'))->toBeFalse()
            ->and(Keen::audits('shop'))->toBeFalse();
    });

    it('throws for a key no package registered', function (): void {
        Keen::audits('ghost');
    })->throws(UnknownPackageException::class);

    it('asks the database nothing', function (): void {
        $queries = 0;
        Event::listen(QueryExecuted::class, function () use (&$queries): void {
            $queries++;
        });

        expect(app(KeenAuditTrail::class)->available())->toBeTrue()
            ->and(Keen::audits('shop'))->toBeTrue()
            ->and($queries)->toBe(0)
            ->and((new NullAuditTrail)->available())->toBeFalse();
    });
});

describe('history rules', function (): void {
    it('stores one rule per package, the later replacing the earlier', function (): void {
        $keen = Keen::authorizeHistory('shop', fn (): bool => false);

        expect($keen)->toBe(app(KeenService::class))
            ->and(Keen::allowsHistory('shop', null))->toBeFalse();

        Keen::authorizeHistory(app(PackageRegistry::class)->get('shop'), fn (): bool => true);

        expect(Keen::allowsHistory('shop', null))->toBeTrue();
    });

    it('accepts a rule for a package not registered yet', function (): void {
        Keen::authorizeHistory('ghost', fn (): bool => false);

        app(PackageRegistry::class)->register(Package::make('ghost', 'RefactorCircus\\Keen\\Tests\\Fixtures\\Ghost'));

        expect(Keen::decidesHistory('ghost'))->toBeTrue()
            ->and(Keen::allowsHistory('ghost', user()))->toBeFalse();
    });

    it('decides once a rule is stored', function (): void {
        expect(Keen::decidesHistory('shop'))->toBeFalse()
            ->and(app(HistoryRules::class)->decides('shop'))->toBeFalse();

        Keen::authorizeHistory('shop', fn (): bool => true);

        expect(Keen::decidesHistory('shop'))->toBeTrue()
            ->and(app(HistoryRules::class)->decides('shop'))->toBeTrue();
    });

    it('allows without a rule, else only when the rule answers true', function (): void {
        $ada = user();
        $grace = user('Grace Hopper');

        expect(Keen::allowsHistory('shop', $ada))->toBeTrue()
            ->and(app(HistoryRules::class)->allows('shop', $ada))->toBeTrue();

        Keen::authorizeHistory('shop', fn (?User $user): bool => $user?->name === 'Grace Hopper');

        expect(Keen::allowsHistory('shop', $ada))->toBeFalse()
            ->and(Keen::allowsHistory('shop', $grace))->toBeTrue()
            ->and(app(HistoryRules::class)->allows('shop', $ada))->toBeFalse()
            ->and(app(HistoryRules::class)->allows('shop', $grace))->toBeTrue();
    });

    it('hands the rule the user and the subject', function (): void {
        $ada = user();
        $product = ProductModel::query()->create(['name' => 'Cog']);
        $seen = [];

        Keen::authorizeHistory('shop', function (?User $user, Model|string|null $subject) use (&$seen): bool {
            $seen[] = [$user?->name, $subject];

            return true;
        });

        Keen::allowsHistory('shop', $ada, $product);
        Keen::allowsHistory('shop', null, ProductModel::class);
        Keen::allowsHistory('shop', $ada);

        expect($seen)->toBe([['Ada Lovelace', $product], [null, ProductModel::class], ['Ada Lovelace', null]]);
    });

    it('refuses when the rule answers anything but true', function (mixed $answer): void {
        Keen::authorizeHistory('shop', fn (): mixed => $answer);

        expect(Keen::allowsHistory('shop', user()))->toBeFalse()
            ->and(app(HistoryRules::class)->allows('shop', user('Grace Hopper')))->toBeFalse();
    })->with([1, 'yes', null, 'true']);
});

describe('Keen::servesHistory()', function (): void {
    it('serves a surface only while the package\'s flag is exactly true', function (mixed $flag, bool $served): void {
        config()->set('ledger.keen.history', ['routes' => $flag, 'mcp' => $flag]);

        expect(Keen::servesHistory(ledger(), 'routes'))->toBe($served)
            ->and(Keen::servesHistory('ledger', 'mcp'))->toBe($served);
    })->with([
        'true' => [true, true],
        'false' => [false, false],
        'the string true' => ['true', false],
        'one' => [1, false],
        'null' => [null, false],
    ]);

    it('serves nothing while the package sets no flag', function (): void {
        ledger();

        expect(Keen::servesHistory('ledger', 'routes'))->toBeFalse()
            ->and(Keen::servesHistory('ledger', 'mcp'))->toBeFalse();
    });

    it('reads each surface\'s flag apart', function (): void {
        expect(Keen::servesHistory('billing', 'routes'))->toBeTrue()
            ->and(Keen::servesHistory('billing', 'mcp'))->toBeFalse()
            ->and(Keen::servesHistory('shop', 'mcp'))->toBeTrue();
    });

    it('serves nothing while keen.history.enabled is off, whatever the flags', function (mixed $off): void {
        config()->set('keen.history.enabled', $off);

        expect(Keen::servesHistory('shop', 'routes'))->toBeFalse()
            ->and(Keen::servesHistory('shop', 'mcp'))->toBeFalse();
    })->with([false, 'false', '0']);

    it('throws for a surface other than routes or mcp', function (): void {
        Keen::servesHistory('shop', 'ui');
    })->throws(InvalidArgumentException::class, 'History is served on the routes or mcp surface, not [ui].');

    it('throws for a key no package registered', function (): void {
        Keen::servesHistory('ghost', 'routes');
    })->throws(UnknownPackageException::class);
});

describe('History::allows()', function (): void {
    it('step 1: refuses a guest while the package authorizes, whatever a rule or ability says', function (): void {
        Keen::authorizeHistory('ledger', fn (): bool => true);
        historyAbility(true);

        expect(historyAllows(ledger(), null))->toBeFalse();
    });

    it('step 1: refuses a guest while the package\'s authorization is off, with or without a subject, whatever allows', function (): void {
        Keen::authorizeHistory('ledger', fn (): bool => true);
        historyAbility(true);
        productPolicy(view: true, viewAny: true);
        $product = ProductModel::query()->create(['name' => 'Cog']);

        expect(historyAllows(ledger(authorizes: false), null))->toBeFalse()
            ->and(historyAllows(ledger(authorizes: false), null, productHistory($product)))->toBeFalse()
            ->and(historyAllows(ledger(authorizes: false), null, productHistory(999)))->toBeFalse();
    });

    it('step 1: refuses a guest a subject without a policy on a package whose authorization is off', function (): void {
        $product = ProductModel::query()->create(['name' => 'Cog']);

        expect(historyAllows(ledger(authorizes: false), null, productHistory($product)))->toBeFalse();
    });

    it('step 2: lets the package\'s rule decide, over the gate ability', function (): void {
        $ada = user();
        $grace = user('Grace Hopper');
        historyAbility(false);
        FakePermissions::install()->grant($ada, 'keen.entries.view');

        Keen::authorizeHistory('ledger', fn (?User $user): bool => $user?->name === 'Grace Hopper');

        expect(historyAllows(ledger(), $grace))->toBeTrue()
            ->and(historyAllows(ledger(), $ada))->toBeFalse();
    });

    it('step 2: lets a refusing rule win over an allowing gate ability and policy', function (): void {
        historyAbility(true);
        productPolicy(view: true, viewAny: true);
        $product = ProductModel::query()->create(['name' => 'Cog']);

        Keen::authorizeHistory('ledger', fn (): bool => false);

        expect(historyAllows(ledger(), user()))->toBeFalse()
            ->and(historyAllows(ledger(), user('Grace Hopper'), productHistory($product)))->toBeFalse();
    });

    it('step 2: hands the rule the model a subject names, or its class once the model is gone', function (): void {
        $product = ProductModel::query()->create(['name' => 'Cog']);
        $seen = [];

        Keen::authorizeHistory('ledger', function (?User $user, Model|string|null $subject) use (&$seen): bool {
            $seen[] = $subject instanceof Model ? $subject->getKey() : $subject;

            return true;
        });

        historyAllows(ledger(), user(), productHistory($product));
        historyAllows(ledger(), user('Grace Hopper'), productHistory(999));
        historyAllows(ledger(), user('Alan Turing'));

        expect($seen)->toBe([$product->id, ProductModel::class, null]);
    });

    it('step 2: refuses when the rule answers anything but true', function (mixed $answer): void {
        Keen::authorizeHistory('ledger', fn (): mixed => $answer);

        expect(historyAllows(ledger(), user()))->toBeFalse();
    })->with([1, 'yes', null]);

    it('step 3: asks view on a subject\'s model and viewAny on its class once the model is gone', function (): void {
        $ada = user();
        historyAbility(false);
        productPolicy(view: true, viewAny: false);
        $product = ProductModel::query()->create(['name' => 'Cog']);

        expect(historyAllows(ledger(), $ada, productHistory($product)))->toBeTrue()
            ->and(historyAllows(ledger(), $ada, productHistory(999)))->toBeFalse();
    });

    it('step 3: lets a refusing policy win over an allowing gate ability and Keen\'s view ability', function (): void {
        $ada = user();
        historyAbility(true);
        FakePermissions::install()->grant($ada, 'keen.entries.view');
        productPolicy(view: false, viewAny: true);
        $product = ProductModel::query()->create(['name' => 'Cog']);

        expect(historyAllows(ledger(), $ada, productHistory($product)))->toBeFalse()
            ->and(historyAllows(ledger(), $ada, productHistory(999)))->toBeTrue();
    });

    it('step 3: decides a subject whose model has no policy by the gate\'s history ability', function (bool $answer): void {
        historyAbility($answer);
        $product = ProductModel::query()->create(['name' => 'Cog']);

        expect(historyAllows(ledger(), user(), productHistory($product)))->toBe($answer)
            ->and(historyAllows(ledger(authorizes: false), user('Grace Hopper'), productHistory($product)))->toBe($answer);
    })->with([true, false]);

    it('step 3: refuses a subject without a policy while the package\'s authorization is off, unless Keen\'s view ability allows', function (): void {
        $grace = user('Grace Hopper');
        FakePermissions::install()->grant($grace, 'keen.entries.view');
        $product = ProductModel::query()->create(['name' => 'Cog']);

        expect(historyAllows(ledger(authorizes: false), user(), productHistory($product)))->toBeFalse()
            ->and(historyAllows(ledger(authorizes: false), user('Alan Turing'), productHistory(999)))->toBeFalse()
            ->and(historyAllows(ledger(authorizes: false), $grace, productHistory($product)))->toBeTrue();
    });

    it('step 5: still refuses the whole history to a user without Keen\'s view ability while authorization is off (D-010)', function (): void {
        FakePermissions::install();

        expect(historyAllows(ledger(authorizes: false), user()))->toBeFalse()
            ->and(historyAllows(ledger(authorizes: false), null))->toBeFalse();
    });

    it('step 4: lets the gate\'s history ability decide, asked with the package key', function (bool $answer): void {
        $asked = [];
        historyAbility($answer, $asked);

        expect(historyAllows(ledger(), user()))->toBe($answer)
            ->and($asked)->toBe([['ledger']]);
    })->with([true, false]);

    it('step 4: asks the ability keen.abilities.history names', function (): void {
        config()->set('keen.abilities.history', 'readLedger');
        historyAbility(false);
        historyAbility(true, name: 'readLedger');

        expect(historyAllows(ledger(), user()))->toBeTrue();
    });

    it('step 4: decides the whole history while the package\'s authorization is off (D-010)', function (): void {
        historyAbility(true);

        expect(historyAllows(ledger(authorizes: false), user()))->toBeTrue();
    });

    it('step 5: falls back to Keen\'s view ability through Permissions', function (): void {
        $ada = user();
        FakePermissions::install()->grant($ada, 'keen.entries.view');

        expect(historyAllows(ledger(), $ada))->toBeTrue()
            ->and(historyAllows(ledger(), user('Grace Hopper')))->toBeFalse();
    });

    it('step 5: asks the view ability keen.abilities.view names', function (): void {
        $ada = user();
        config()->set('keen.abilities.view', 'audit.read');
        FakePermissions::install()->grant($ada, 'audit.read');

        expect(historyAllows(ledger(), $ada))->toBeTrue();
    });

    it('skips the gate step while keen.abilities.history is empty', function (mixed $empty): void {
        $ada = user();
        historyAbility(true);
        FakePermissions::install()->grant($ada, 'keen.entries.view');
        config()->set('keen.abilities.history', $empty);

        expect(historyAllows(ledger(), $ada))->toBeTrue()
            ->and(historyAllows(ledger(), user('Grace Hopper')))->toBeFalse();
    })->with([null, '']);
});
