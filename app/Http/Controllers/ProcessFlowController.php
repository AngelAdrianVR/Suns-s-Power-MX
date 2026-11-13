<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class ProcessFlowController extends Controller
{
    /**
     * Diagrama del proceso operativo completo (visita técnica → postventa).
     * Restringido a administradores.
     */
    public function index()
    {
        $user = Auth::user();

        $isAdmin = $user && $user->roles
            ->pluck('name')
            ->map(fn ($role) => mb_strtolower($role))
            ->intersect(['admin', 'administrador', 'super admin', 'gerente'])
            ->isNotEmpty();

        abort_unless($isAdmin, 403, 'Solo los administradores pueden ver el diagrama de procesos.');

        return Inertia::render('Setting/ProcessFlow/Index');
    }
}
