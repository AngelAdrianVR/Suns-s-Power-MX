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

        abort_unless(
            $user && $user->checkPermissionTo('settings.general'),
            403,
            'No tienes permiso para ver el diagrama de procesos.'
        );

        return Inertia::render('Setting/ProcessFlow/Index');
    }
}
