<?php

namespace App\Http\Middleware;

use App\Models\User;
use EduKSX\Core\Access\Abilities;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            // Nur Anzeigename und Rechte; keine weiteren Kontodaten an die Oberfläche
            'auth' => $user instanceof User ? [
                'user' => ['name' => $user->name, 'role' => $user->role],
                'can' => $this->abilities($user),
            ] : null,
            'flash' => [
                'status' => $request->hasSession() ? $request->session()->get('status') : null,
            ],
        ];
    }

    /** @return array<string, bool> */
    private function abilities(User $user): array
    {
        $can = [];
        foreach (array_keys(Abilities::all()) as $ability) {
            $can[$ability] = Gate::forUser($user)->allows($ability);
        }

        return $can;
    }
}
