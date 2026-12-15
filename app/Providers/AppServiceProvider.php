<?php

namespace App\Providers;

use App\Database\Query\Grammars\CaseInsensitivePostgresGrammar;
use App\Livewire\Hooks\EnsureLivewireActionPermission;
use App\Models\User;
use App\Services\AlertaEmpresaService;
use App\Services\EmpresaContractUserSyncService;
use App\Support\AclPermissionRegistry;
use App\Support\IndexedPermissionRegistrar;
use App\Support\ServiceAvailability;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as BladeView;
use Livewire\Livewire;
use Opcodes\LogViewer\LogFile;
use Opcodes\LogViewer\LogFolder;
use Spatie\Permission\PermissionRegistrar;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->app->singleton(PermissionRegistrar::class, IndexedPermissionRegistrar::class);

        $connection = DB::connection();
        if ($connection->getDriverName() === 'pgsql') {
            $connection->setQueryGrammar(new CaseInsensitivePostgresGrammar($connection));
        }

        // Force Bootstrap paginator markup globally (AdminLTE uses Bootstrap).
        Paginator::useBootstrapFive();

        Livewire::componentHook(EnsureLivewireActionPermission::class);

        View::composer('adminlte::page', function (BladeView $view): void {
            if (request()->routeIs('dashboard') && auth('web')->check()) {
                $view->with('empresaContractAlerts', app(EmpresaContractUserSyncService::class)
                    ->buildExpirationAlertsForUser(auth('web')->user()));
            }
        });

        View::composer('alertas_empresa.partials.recipient-modal', function (BladeView $view): void {
            $view->with('alertaEmpresaPendiente', app(AlertaEmpresaService::class)
                ->siguienteNoLeida(auth('web')->user()));
        });

        // Menus, @can and can: middleware must honor the same administrator
        // access as route.permission, even while role grants are being repaired.
        Gate::before(function ($user, string $ability): ?bool {
            if ($user instanceof User && $user->isSuperAdmin()
                && AclPermissionRegistry::permissionExists($ability)) {
                return true;
            }

            return null;
        });

        // Keep reports available to administrators before their role permissions are synchronized.
        foreach ([
            'reportes.operacion-regional',
            'feature.reportes.operacion-regional.search',
            'feature.reportes.operacion-regional.export-pdf',
            'feature.reportes.operacion-regional.export-excel',
            'reportes.pendientes-entrega',
            'feature.reportes.pendientes-entrega.search',
            'feature.reportes.pendientes-entrega.export-pdf',
            'feature.reportes.pendientes-entrega.export-excel',
        ] as $permission) {
            Gate::define($permission, fn ($user): bool => $user instanceof User && $user->isSuperAdmin());
        }

        Gate::define('cliente-panel', function (): bool {
            return auth('cliente')->check();
        });
        Gate::define('cliente-delivery-express-menu', fn (): bool => auth('cliente')->check()
            && ServiceAvailability::isEnabled('solicitud'));
        Gate::define('admin-only-menu', fn ($user = null): bool => $this->userIsSuperAdmin($user));

        Gate::define('viewPulse', fn ($user = null): bool => $this->userCanInternalWindow($user, 'pulse'));
        Gate::define('viewLogViewer', fn ($user = null): bool => $this->userCanInternalWindow($user, 'log-viewer.index'));
        Gate::define('downloadLogFile', fn ($user = null, ?LogFile $file = null): bool => $this->userCanInternalWindow($user, 'log-viewer.index'));
        Gate::define('downloadLogFolder', fn ($user = null, ?LogFolder $folder = null): bool => $this->userCanInternalWindow($user, 'log-viewer.index'));
        Gate::define('deleteLogFile', fn ($user = null, ?LogFile $file = null): bool => $this->userCanInternalWindow($user, 'log-viewer.index'));
        Gate::define('deleteLogFolder', fn ($user = null, ?LogFolder $folder = null): bool => $this->userCanInternalWindow($user, 'log-viewer.index'));

        Blade::if('aclcan', function (string $action, mixed $component = null, ?string $moduleOverride = null): bool {
            $user = auth()->user();

            if (! $user) {
                return false;
            }

            $superAdminRole = (string) config('acl.super_admin_role', 'administrador');

            if ($superAdminRole !== '' && method_exists($user, 'hasRole') && $user->hasRole($superAdminRole)) {
                return true;
            }

            $moduleKeys = [];

            if (is_string($moduleOverride) && $moduleOverride !== '') {
                $moduleKeys[] = $moduleOverride;
            } elseif (is_object($component)) {
                $moduleKeys = AclPermissionRegistry::moduleKeysForLivewireComponent($component::class, $component);
            } elseif (is_string($component) && $component !== '') {
                $moduleKeys = AclPermissionRegistry::moduleKeysForLivewireComponent($component);
            } else {
                $routeName = request()->route()?->getName();

                if (is_string($routeName) && $routeName !== '') {
                    [$moduleKey] = AclPermissionRegistry::splitPermissionName($routeName);
                    $moduleKeys[] = $moduleKey;
                }
            }

            $moduleKeys = array_values(array_unique(array_filter($moduleKeys, fn ($moduleKey): bool => is_string($moduleKey) && $moduleKey !== '')));

            foreach ($moduleKeys as $moduleKey) {
                // Button visibility must be strict by feature action.
                // Do not grant button access through broad/manage or route permissions.
                $permissions = ['feature.'.$moduleKey.'.'.$action];
                $existingPermissions = AclPermissionRegistry::existingPermissionsFrom($permissions);

                if ($existingPermissions === []) {
                    if ((bool) config('acl.route_permission.allow_when_permission_missing', true)) {
                        continue;
                    }

                    continue;
                }

                foreach ($existingPermissions as $permission) {
                    if ($user->can($permission)) {
                        return true;
                    }
                }
            }

            return false;
        });
    }

    private function userCanInternalWindow(mixed $user, string $permission): bool
    {
        if (! $user || ! auth('web')->check()) {
            return false;
        }

        if (auth('cliente')->check() && ! auth('web')->check()) {
            return false;
        }

        if ($this->userIsSuperAdmin($user)) {
            return true;
        }

        return method_exists($user, 'can') && $user->can($permission);
    }

    private function userIsSuperAdmin(mixed $user): bool
    {
        if (! $user || ! auth('web')->check()) {
            return false;
        }

        $superAdminRole = (string) config('acl.super_admin_role', 'administrador');

        return $superAdminRole !== ''
            && method_exists($user, 'hasRole')
            && $user->hasRole($superAdminRole);
    }
}
