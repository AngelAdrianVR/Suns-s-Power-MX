<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;

class BranchContextController extends Controller
{
    public function switch(Request $request)
    {
        $request->validate([
            'branch_id' => 'required|exists:branches,id'
        ]);

        abort_unless(
            $request->user() && $request->user()->checkPermissionTo('settings.general'),
            403,
            'No tienes permiso para cambiar de sucursal.'
        );

        Session::put('current_branch_id', $request->branch_id);

        return back()->with('success', 'Sucursal cambiada correctamente.');
    }
}