<?php

namespace App\Http\Controllers\Admin;

use App\Access\RoleModel;
use App\Access\RoleOverview;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

/** Administration › Rollen und Berechtigungen (#912): nur ansehen, keine Namen von Personen. */
class RoleOverviewController extends Controller
{
    public function index(Request $request): Response
    {
        $roles = RoleOverview::roles();

        return Inertia::render('admin/rollen/index', [
            'roles' => array_map(fn (array $role): array => Arr::except($role, ['rights', 'short']), $roles),
            'selected' => self::selected($request, $roles),
            'assignments' => RoleModel::active(),
        ]);
    }

    public function pages(Request $request): Response
    {
        $roles = RoleOverview::roles();

        return Inertia::render('admin/rollen/seiten', [
            'roles' => array_map(fn (array $role): array => Arr::only($role, ['id', 'area', 'name', 'short', 'scope', 'with']), $roles),
            'pages' => RoleOverview::pages($roles),
            'selected' => self::selected($request, $roles),
            'single' => $request->query('rolle') !== null,
        ]);
    }

    /** @param list<array{id: string}> $roles */
    private static function selected(Request $request, array $roles): string
    {
        $role = $request->query('rolle');

        return is_string($role) && in_array($role, array_column($roles, 'id'), true) ? $role : $roles[0]['id'];
    }
}
