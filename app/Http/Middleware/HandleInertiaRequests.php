<?php

namespace App\Http\Middleware;

use App\Domains\Identity\Models\Organization;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $organization = $user?->organization_id
            ? Organization::query()->find($user->organization_id, ['id', 'currency', 'usd_lkr_rate'])
            : null;

        return [
            ...parent::share($request),
            'organization' => $organization ? [
                'currency' => $organization->currency ?: 'LKR',
                'usd_lkr_rate' => $organization->usd_lkr_rate !== null ? (float) $organization->usd_lkr_rate : null,
            ] : null,
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'organization_id' => $user->organization_id,
                    'roles' => $user->getRoleNames(),
                    'permissions' => $user->getAllPermissions()->pluck('name'),
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'appName' => config('app.name'),
        ];
    }
}
