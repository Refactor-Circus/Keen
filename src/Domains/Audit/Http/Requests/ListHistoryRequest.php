<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Domains\Audit\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Keen\Audit\History;
use RefactorCircus\Keen\Keen;
use RefactorCircus\Keystone\Http\Requests\Request;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;

/**
 * `GET {prefix}/history`: a package's audit entries, newest first, cursor
 * paginated, as `{data, next_cursor}`. The route's `package` default names
 * the package; Keen serves the route for every package but itself.
 */
final class ListHistoryRequest extends Request
{
    public function authorize(): bool
    {
        return app(History::class)->allows($this->package(), $this->user(), $this->all());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return History::rules();
    }

    public function persist(): JsonResponse
    {
        $history = app(History::class);

        if (! $history->available()) {
            return new JsonResponse(['message' => 'No audit log is available.'], 404);
        }

        if (! app(Keen::class)->audits($this->package())) {
            return new JsonResponse(['message' => 'Auditing is turned off for this package.'], 404);
        }

        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return new JsonResponse($history->page($this->package(), $validated)->toArray());
    }

    /**
     * The package the route serves the history of, not the one this class
     * belongs to.
     */
    protected function package(): Package
    {
        $key = $this->route('package');

        return app(PackageRegistry::class)->get(is_string($key) ? $key : '');
    }
}
