@extends('adminlte::page')

@section('title', 'Clientes DELIVERY EXPRESS')

@section('content')
    <div class="container-fluid">
        <div class="row">
            <div class="col-sm-12">
                <div class="card">
                    <div class="card-header">
                        <span>Clientes DELIVERY EXPRESS</span>
                        <span class="badge badge-primary float-right">
                            {{ trans_choice(
                                $search === '' ? '{1} :count cliente|[0,*] :count clientes' : '{1} :count coincidencia|[0,*] :count coincidencias',
                                $clientes->total(),
                                ['count' => number_format($clientes->total(), 0, ',', '.')],
                            ) }}
                        </span>
                    </div>

                    <div class="card-body">
                        <form method="GET" action="{{ route('clientes-admin.index') }}" role="search" class="mb-3">
                            <div class="row">
                                <div class="col-md-9 col-lg-7">
                                    <label for="clientes-search">Buscar clientes</label>
                                    <div class="input-group">
                                        <input type="search" id="clientes-search" name="q" class="form-control"
                                            value="{{ $search }}" placeholder="Nombre, correo, código, CI o teléfono">
                                        <div class="input-group-append">
                                            <button type="submit" class="btn btn-primary">
                                                <i class="fas fa-search mr-1" aria-hidden="true"></i>Buscar
                                            </button>
                                            @if ($search !== '')
                                                <a href="{{ route('clientes-admin.index') }}" class="btn btn-outline-secondary">Limpiar</a>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </form>

                        <div class="table-responsive">
                            <table class="table table-striped table-hover">
                                <thead>
                                    <tr>
                                        <th>No</th>
                                        <th>Nombre</th>
                                        <th>Email</th>
                                        <th>Codigo</th>
                                        <th>Rol Legacy</th>
                                        <th>Roles Cliente</th>
                                        <th>Proveedor</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($clientes as $cliente)
                                        <tr>
                                            <td>{{ ++$i }}</td>
                                            <td>{{ $cliente->name }}</td>
                                            <td>{{ $cliente->email }}</td>
                                            <td>{{ $cliente->codigo_cliente }}</td>
                                            <td>{{ $cliente->rol ?: '-' }}</td>
                                            <td>
                                                @php($roleNames = $cliente->getRoleNames())
                                                @if ($roleNames->isNotEmpty())
                                                    @foreach ($roleNames as $roleName)
                                                        <span class="badge badge-warning">{{ $roleName }}</span>
                                                    @endforeach
                                                @else
                                                    <span class="text-muted">Sin roles</span>
                                                @endif
                                            </td>
                                            <td>{{ strtoupper((string) $cliente->provider) }}</td>
                                            <td class="text-nowrap">
                                                @if (auth('web')->user()?->isSuperAdmin() && !session()->has('impersonator_id') && !session()->has('impersonator_cliente_admin_id'))
                                                    <form method="POST" action="{{ route('clientes-admin.impersonate', $cliente) }}" class="d-inline">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-success" title="Ingresar con este cliente">
                                                            <i class="fas fa-sign-in-alt mr-1"></i>Ingresar
                                                        </button>
                                                    </form>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="8" class="text-center text-muted py-4">
                                                {{ $search === '' ? 'No hay clientes registrados.' : 'No se encontraron clientes para esta búsqueda.' }}
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                {!! $clientes->links() !!}
            </div>
        </div>
    </div>
    @include('footer')
@endsection
