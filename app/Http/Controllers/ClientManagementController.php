<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class ClientManagementController extends Controller
{
    public function index(Request $request): View
    {
        $term = $request->query('q');
        $search = is_string($term) ? trim($term) : '';
        $query = Cliente::query()->with('roles');

        if ($search !== '') {
            $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

            $query->where(function (Builder $matches) use ($pattern): void {
                foreach (['name', 'email', 'codigo_cliente', 'rol', 'provider', 'numero_carnet', 'complemento', 'razon_social', 'telefono', 'direccion'] as $column) {
                    $matches->orWhereRaw("LOWER({$column}) LIKE LOWER(?) ESCAPE '!'", [$pattern]);
                }

                $matches->orWhereHas('roles', function (Builder $roles) use ($pattern): void {
                    $roles->whereRaw("LOWER(name) LIKE LOWER(?) ESCAPE '!'", [$pattern]);
                });
            });
        }

        $clientes = $query
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('client-management.index', compact('clientes', 'search'))
            ->with('i', ($clientes->currentPage() - 1) * $clientes->perPage());
    }

    public function impersonate(Request $request, Cliente $cliente): RedirectResponse
    {
        $administrator = Auth::guard('web')->user();

        abort_unless($administrator?->isSuperAdmin(), 403, 'Solo el administrador puede ingresar como un cliente.');
        abort_if($request->session()->has('impersonator_id'), 403, 'Finaliza primero la sesion actual de usuario.');
        abort_if($request->session()->has('impersonator_cliente_admin_id'), 403, 'Ya existe una sesion de cliente iniciada por el administrador.');

        Auth::guard('cliente')->login($cliente);
        $request->session()->put('impersonator_cliente_admin_id', (int) $administrator->id);
        $request->session()->regenerate();

        Log::notice('El administrador ingreso al portal como cliente Delivery Express.', [
            'administrator_id' => $administrator->id,
            'cliente_id' => $cliente->id,
            'ip' => $request->ip(),
        ]);

        return redirect()
            ->route('clientes.dashboard')
            ->with('success', 'Ahora estas usando el perfil de '.$cliente->name.'.');
    }

    public function stopImpersonating(Request $request): RedirectResponse
    {
        $administratorId = (int) $request->session()->get('impersonator_cliente_admin_id', 0);
        $administrator = Auth::guard('web')->user();

        abort_unless(
            $administratorId > 0
                && (int) $administrator?->id === $administratorId
                && $administrator?->isSuperAdmin(),
            403,
            'No existe una sesion valida de administrador para finalizar.'
        );

        $clienteId = (int) Auth::guard('cliente')->id();
        Auth::guard('cliente')->logout();
        $request->session()->forget('impersonator_cliente_admin_id');
        $request->session()->regenerate();

        Log::notice('El administrador finalizo la sesion como cliente Delivery Express.', [
            'administrator_id' => $administratorId,
            'cliente_id' => $clienteId,
            'ip' => $request->ip(),
        ]);

        return redirect()
            ->route('clientes-admin.index')
            ->with('success', 'Volviste a tu cuenta de administrador.');
    }
}
