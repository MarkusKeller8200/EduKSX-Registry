<?php

namespace App\Http\Controllers;

use App\Access\OwnRights;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Eigene Rollen und Rechte ansehen (#530): nimmt keine Angabe entgegen, immer nur das angemeldete Konto. */
class OwnRightsController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return Inertia::render('konto/rechte', OwnRights::of($user));
    }
}
