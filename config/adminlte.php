<?php

use App\Menu\Filters\MaintenanceAlertBadgeFilter;
use App\Menu\Filters\PanelContextFilter;
use App\Menu\Filters\RoutePermissionFilter;
use JeroenNoten\LaravelAdminLte\Menu\Filters\ActiveFilter;
use JeroenNoten\LaravelAdminLte\Menu\Filters\ClassesFilter;
use JeroenNoten\LaravelAdminLte\Menu\Filters\DataFilter;
use JeroenNoten\LaravelAdminLte\Menu\Filters\GateFilter;
use JeroenNoten\LaravelAdminLte\Menu\Filters\HrefFilter;
use JeroenNoten\LaravelAdminLte\Menu\Filters\LangFilter;
use JeroenNoten\LaravelAdminLte\Menu\Filters\SearchFilter;

$config = [

    /*
    |--------------------------------------------------------------------------
    | Title
    |--------------------------------------------------------------------------
    |
    | Here you can change the default title of your admin panel.
    |
    | For detailed instructions you can look the title section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Basic-Configuration
    |
    */

    'title' => 'SIOP',
    'title_prefix' => '',
    'title_postfix' => '| SIOP',

    /*
    |--------------------------------------------------------------------------
    | Favicon
    |--------------------------------------------------------------------------
    |
    | Here you can activate the favicon.
    |
    | For detailed instructions you can look the favicon section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Basic-Configuration
    |
    */

    'use_ico_only' => true,
    'use_full_favicon' => true,

    /*
    |--------------------------------------------------------------------------
    | Google Fonts
    |--------------------------------------------------------------------------
    |
    | Here you can allow or not the use of external google fonts. Disabling the
    | google fonts may be useful if your admin panel internet access is
    | restricted somehow.
    |
    | For detailed instructions you can look the google fonts section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Basic-Configuration
    |
    */

    'google_fonts' => [
        'allowed' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin Panel Logo
    |--------------------------------------------------------------------------
    |
    | Here you can change the logo of your admin panel.
    |
    | For detailed instructions you can look the logo section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Basic-Configuration
    |
    */

    'logo' => '<b>SIOP</b>',
    'logo_img' => 'images/AGBClogo1.png',
    'logo_img_class' => 'brand-image img-circle',
    'logo_img_xl' => null,
    'logo_img_xl_class' => 'brand-image-xs',
    'logo_img_alt' => 'SIOP',

    /*
    |--------------------------------------------------------------------------
    | Authentication Logo
    |--------------------------------------------------------------------------
    |
    | Here you can setup an alternative logo to use on your login and register
    | screens. When disabled, the admin panel logo will be used instead.
    |
    | For detailed instructions you can look the auth logo section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Basic-Configuration
    |
    */

    'auth_logo' => [
        'enabled' => true,
        'img' => [
            'path' => 'images/AGBClogo1.png',
            'alt' => 'TrackingBO',
            'class' => '',
            'width' => 50,
            'height' => 50,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Preloader Animation
    |--------------------------------------------------------------------------
    |
    | Here you can change the preloader animation configuration. Currently, two
    | modes are supported: 'fullscreen' for a fullscreen preloader animation
    | and 'cwrapper' to attach the preloader animation into the content-wrapper
    | element and avoid overlapping it with the sidebars and the top navbar.
    |
    | For detailed instructions you can look the preloader section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Basic-Configuration
    |
    */

    'preloader' => [
        'enabled' => false,
        'mode' => 'fullscreen',
        'img' => [
            'path' => 'images/AGBClogo1.png',
            'alt' => 'TrackingBo',
            'effect' => 'animation__shake',
            'width' => 60,
            'height' => 60,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Menu
    |--------------------------------------------------------------------------
    |
    | Here you can activate and change the user menu.
    |
    | For detailed instructions you can look the user menu section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Basic-Configuration
    |
    */

    'usermenu_enabled' => true,
    'usermenu_header' => true,
    'usermenu_header_class' => 'bg-primary',
    'usermenu_image' => true,
    'usermenu_desc' => true,
    'usermenu_profile_url' => true,

    /*
    |--------------------------------------------------------------------------
    | Layout
    |--------------------------------------------------------------------------
    |
    | Here we change the layout of your admin panel.
    |
    | For detailed instructions you can look the layout section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Layout-and-Styling-Configuration
    |
    */

    'layout_topnav' => null,
    'layout_boxed' => null,
    'layout_fixed_sidebar' => true,
    'layout_fixed_navbar' => true,
    'layout_fixed_footer' => true,
    'layout_dark_mode' => null,

    /*
    |--------------------------------------------------------------------------
    | Authentication Views Classes
    |--------------------------------------------------------------------------
    |
    | Here you can change the look and behavior of the authentication views.
    |
    | For detailed instructions you can look the auth classes section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Layout-and-Styling-Configuration
    |
    */

    'classes_auth_card' => 'card-outline card-primary',
    'classes_auth_header' => '',
    'classes_auth_body' => '',
    'classes_auth_footer' => '',
    'classes_auth_icon' => '',
    'classes_auth_btn' => 'btn-flat btn-primary',

    /*
    |--------------------------------------------------------------------------
    | Admin Panel Classes
    |--------------------------------------------------------------------------
    |
    | Here you can change the look and behavior of the admin panel.
    |
    | For detailed instructions you can look the admin panel classes here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Layout-and-Styling-Configuration
    |
    */

    'classes_body' => '',
    'classes_brand' => '',
    'classes_brand_text' => '',
    'classes_content_wrapper' => '',
    'classes_content_header' => '',
    'classes_content' => '',
    'classes_sidebar' => 'sidebar-dark-primary elevation-4',
    'classes_sidebar_nav' => '',
    'classes_topnav' => 'navbar-primary navbar-dark',
    'classes_topnav_nav' => 'navbar-expand',
    'classes_topnav_container' => 'container',

    /*
    |--------------------------------------------------------------------------
    | Sidebar
    |--------------------------------------------------------------------------
    |
    | Here we can modify the sidebar of the admin panel.
    |
    | For detailed instructions you can look the sidebar section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Layout-and-Styling-Configuration
    |
    */

    'sidebar_mini' => 'lg',
    'sidebar_collapse' => false,
    'sidebar_collapse_auto_size' => false,
    'sidebar_collapse_remember' => true,
    'sidebar_collapse_remember_no_transition' => true,
    'sidebar_scrollbar_theme' => 'os-theme-light',
    'sidebar_scrollbar_auto_hide' => 'l',
    'sidebar_nav_accordion' => true,
    'sidebar_nav_animation_speed' => 300,

    /*
    |--------------------------------------------------------------------------
    | Control Sidebar (Right Sidebar)
    |--------------------------------------------------------------------------
    |
    | Here we can modify the right sidebar aka control sidebar of the admin panel.
    |
    | For detailed instructions you can look the right sidebar section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Layout-and-Styling-Configuration
    |
    */

    'right_sidebar' => false,
    'right_sidebar_icon' => 'fas fa-cogs',
    'right_sidebar_theme' => 'dark',
    'right_sidebar_slide' => true,
    'right_sidebar_push' => true,
    'right_sidebar_scrollbar_theme' => 'os-theme-light',
    'right_sidebar_scrollbar_auto_hide' => 'l',

    /*
    |--------------------------------------------------------------------------
    | URLs
    |--------------------------------------------------------------------------
    |
    | Here we can modify the url settings of the admin panel.
    |
    | For detailed instructions you can look the urls section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Basic-Configuration
    |
    */

    'use_route_url' => false,
    'dashboard_url' => '/',
    'logout_url' => 'logout',
    'login_url' => 'login',
    'register_url' => 'register',
    'password_reset_url' => 'password/reset',
    'password_email_url' => 'password/email',
    'profile_url' => 'profile',

    /*
    |--------------------------------------------------------------------------
    | Laravel Mix
    |--------------------------------------------------------------------------
    |
    | Here we can enable the Laravel Mix option for the admin panel.
    |
    | For detailed instructions you can look the laravel mix section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Other-Configuration
    |
    */

    'enabled_laravel_mix' => false,
    'laravel_mix_css_path' => 'css/app.css',
    'laravel_mix_js_path' => 'js/app.js',

    /*
    |--------------------------------------------------------------------------
    | Menu Items
    |--------------------------------------------------------------------------
    |
    | Here we can modify the sidebar/top navigation of the admin panel.
    |
    | For detailed instructions you can look here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Menu-Configuration
    |
    */

    'menu' => [
        // Navbar items:
        [
            'type' => 'navbar-search',
            'text' => 'search',
            'topnav_right' => true,
        ],
        [
            'type' => 'fullscreen-widget',
            'topnav_right' => true,
        ],

        // Sidebar items:
        [
            'type' => 'sidebar-menu-search',
            'text' => 'Buscar en el menú...',
        ],
        [
            'header' => 'CLIENTE',
            'can' => 'cliente-panel',
            'context' => 'cliente',
        ],
        [
            'text' => 'Panel Cliente',
            'url' => 'clientes/dashboard',
            'icon' => 'fas fa-user-circle',
            'can' => 'cliente-panel',
            'context' => 'cliente',
        ],
        [
            'text' => 'Nueva Solicitud',
            'url' => 'clientes/solicitudes/nueva',
            'icon' => 'fas fa-file-signature',
            'can' => 'cliente-delivery-express-menu',
            'context' => 'cliente',
        ],
        [
            'text' => 'Mis Solicitudes',
            'url' => 'clientes/mis-solicitudes',
            'icon' => 'fas fa-folder-open',
            'can' => 'cliente-panel',
            'context' => 'cliente',
        ],
        ['header' => 'SISTEMA DE INFORMACION'],
        [
            'text' => 'Sistemas',
            'icon' => 'fas fa-laptop-code',
            'can' => 'solicitudes-cambio.index',
            'submenu' => [
                [
                    'text' => 'Solicitar cambios',
                    'url' => 'sistemas/solicitar-cambios',
                    'icon' => 'fas fa-file-signature',
                    'can' => 'solicitudes-cambio.index',
                    'active' => ['sistemas/solicitar-cambios*'],
                ],
                [
                    'text' => 'Métricas de uso',
                    'url' => 'sistemas/metricas-uso',
                    'icon' => 'fas fa-chart-bar',
                    'can' => 'feature.solicitudes-cambio.manage',
                    'active' => ['sistemas/metricas-uso*'],
                ],
            ],
        ],
        [
            'text' => 'Administrador',
            'icon' => 'fas fa-user-shield',
            'submenu' => [
                [
                    'text' => 'Catastro privado',
                    'icon' => 'fas fa-map-marked-alt',
                    'url' => 'administrador/catastro',
                    'active' => ['administrador/catastro*'],
                    'can' => 'admin-only-menu',
                ],
                [
                    'text' => 'Bastiones',
                    'icon' => 'fas fa-shield-alt',
                    'submenu' => [
                        [
                            'text' => 'Recuperar paquetes',
                            'url' => 'bastiones/paquetes',
                            'icon' => 'fas fa-undo-alt',
                            'can' => 'bastiones.index',
                        ],
                        [
                            'text' => 'Reporte de Bastión',
                            'url' => 'bastiones/reporte',
                            'icon' => 'fas fa-file-alt',
                        ],
                    ],
                ],
                [
                    'text' => 'Configuraciones',
                    'icon' => 'fas fa-cogs',
                    'submenu' => [
                        [
                            'text' => 'Impotaciones',
                            'icon' => 'fas fa-file-import',
                            'submenu' => [
                                [
                                    'text' => 'Tarifas',
                                    'icon' => 'fas fa-tags',
                                    'submenu' => [
                                        [
                                            'text' => 'Importar Tarifas',
                                            'url' => 'tarifa-contrato/import',
                                            'icon' => 'fas fa-file-excel',
                                        ],
                                    ],
                                ],
                                [
                                    'text' => 'Paquetes',
                                    'icon' => 'fas fa-boxes',
                                    'submenu' => [
                                        [
                                            'text' => 'Importacion de Paquetes',
                                            'url' => 'importar/paquets',
                                            'icon' => 'fas fa-upload',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        [
                            'text' => 'Configuracion de tarifas',
                            'icon' => 'fas fa-tags',
                            'submenu' => [
                                [
                                    'text' => 'Tarifario contratos',
                                    'icon' => 'fas fa-file-contract',
                                    'submenu' => [
                                        [
                                            'text' => 'Tarifarios por año',
                                            'url' => 'tarifa-contrato/tarifarios',
                                            'icon' => 'fas fa-calendar-alt',
                                        ],
                                        [
                                            'text' => 'Servicios por año',
                                            'url' => 'tarifa-contrato/servicios',
                                            'icon' => 'fas fa-list-alt',
                                        ],
                                        [
                                            'text' => 'Tarifas',
                                            'url' => 'tarifa-contrato',
                                            'icon' => 'fas fa-file-invoice-dollar',
                                        ],
                                    ],
                                ],
                                [
                                    'text' => 'EMS',
                                    'icon' => 'fas fa-shipping-fast',
                                    'submenu' => [
                                        [
                                            'text' => 'Tarifarios padre',
                                            'url' => 'tarifario-padre',
                                            'icon' => 'fas fa-layer-group',
                                        ],
                                        [
                                            'text' => 'Servicios',
                                            'url' => 'servicios',
                                            'icon' => 'fas fa-concierge-bell',
                                        ],
                                        [
                                            'text' => 'Tarifas',
                                            'url' => 'tarifario',
                                            'icon' => 'fas fa-tags',
                                        ],
                                    ],
                                ],
                                [
                                    'text' => 'Delivery Express',
                                    'icon' => 'fas fa-motorcycle',
                                    'submenu' => [
                                        [
                                            'text' => 'Servicios extras',
                                            'url' => 'servicio-extras',
                                            'icon' => 'fas fa-plus-square',
                                        ],
                                        [
                                            'text' => 'Tarifas',
                                            'url' => 'tarifario-tiktoker',
                                            'icon' => 'fas fa-hashtag',
                                        ],
                                    ],
                                ],
                                [
                                    'text' => 'Conceptos Facturables',
                                    'url' => 'conceptos-facturacion',
                                    'icon' => 'fas fa-file-invoice',
                                ],
                                [
                                    'text' => 'Origenes',
                                    'url' => 'origenes',
                                    'icon' => 'fas fa-route',
                                ],
                                [
                                    'text' => 'Destinos',
                                    'url' => 'destinos',
                                    'icon' => 'fas fa-map-marker-alt',
                                ],
                                [
                                    'text' => 'Pesos',
                                    'url' => 'pesos',
                                    'icon' => 'fas fa-weight-hanging',
                                ],
                            ],
                        ],
                        [
                            'text' => 'Gestion Usuarios',
                            'icon' => 'fas fa-users',
                            // 'can'  => 'users.index',
                            'submenu' => [

                                [
                                    'text' => 'Ingresos',
                                    'url' => 'ingresos',
                                    'icon' => 'fas fa-sign-in-alt',
                                ],
                                [
                                    'text' => 'Usuarios empresas',
                                    'url' => 'users/empresas',
                                    'icon' => 'fas fa-building',
                                ],
                                [
                                    'text' => 'Mandar solicitud de llenado a empresas',
                                    'url' => 'empresa/solicitud-llenado',
                                    'icon' => 'fas fa-clipboard-list',
                                    'can' => 'users.empresas',
                                ],
                                [
                                    'text' => 'Empresas',
                                    'url' => 'empresas',
                                    'icon' => 'fas fa-building',
                                ],
                                [
                                    'text' => 'Historial de empresas',
                                    'url' => 'empresas/historial',
                                    'icon' => 'fas fa-history',
                                    'can' => 'empresas.historial.index',
                                ],
                                [
                                    'text' => 'Habilitar servicio adicional',
                                    'url' => 'administrador/servicios-adicionales',
                                    'icon' => 'fas fa-exchange-alt',
                                    'can' => 'servicios-adicionales.index',
                                ],
                                [
                                    'text' => 'Permisos',
                                    'url' => 'permissions',
                                    'icon' => 'fas fa-key',
                                ],
                            ],
                        ],
                        [
                            'text' => 'Gestion Clientes',
                            'icon' => 'fas fa-user-friends',
                            'submenu' => [
                                [
                                    'text' => 'Ver Clientes',
                                    'url' => 'clientes-admin',
                                    'icon' => 'fas fa-address-book',
                                ],
                                [
                                    'text' => 'Roles Clientes',
                                    'url' => 'cliente-roles',
                                    'icon' => 'fas fa-user-shield',
                                ],
                            ],
                        ],
                        [
                            'text' => 'Estados',
                            'url' => 'estados',
                            'icon' => 'fas fa-flag',
                        ],
                        [
                            'text' => 'Auditoria',
                            'url' => 'auditoria',
                            'icon' => 'fas fa-clipboard-list',
                        ],
                        [
                            'text' => 'Ventanillas',
                            'url' => 'ventanillas',
                            'icon' => 'fas fa-window-restore',
                        ],
                        [
                            'text' => 'Sucursales',
                            'url' => 'sucursales',
                            'icon' => 'fas fa-building',
                        ],
                        [
                            'text' => 'Rendimiento',
                            'url' => '/pulse',

                            'icon' => 'fas fa-chart-line',
                        ],

                        [
                            'text' => 'Tracking Local',
                            'url' => '/tracking-local-event-rules',
                            'icon' => 'fas fa-eye',
                            'can' => 'admin-only-menu',
                        ],
                        [
                            'text' => 'Aplicación',
                            'url' => '/configuracion/aplicacion',
                            'icon' => 'fas fa-mobile-alt',
                        ],
                        [
                            'text' => 'Logs',
                            'url' => '/log-viewer',

                            'icon' => 'fas fa-file-alt',
                        ],
                    ],
                ],
                [
                    'text' => 'Empresa',
                    'icon' => 'fas fa-building',
                    'submenu' => [
                        [
                            'text' => 'Generar códigos',
                            'url' => 'codigo-empresa',
                            'icon' => 'fas fa-qrcode',
                        ],
                        [
                            'text' => 'Guías Empresa',
                            'url' => 'empresa/guias',
                            'icon' => 'fas fa-file-alt',
                        ],
                    ],
                ],
                [
                    'text' => 'Habilitaciones',
                    'icon' => 'fas fa-toggle-on',
                    'can' => 'admin-only-menu',
                    'submenu' => [
                        [
                            'text' => 'Habilitaciones',
                            'url' => 'administrador/habilitaciones',
                            'icon' => 'fas fa-toggle-on',
                            'can' => 'admin-only-menu',
                            'active' => ['administrador/habilitaciones'],
                        ],
                        [
                            'text' => 'Habilitar servicio adicional',
                            'url' => 'administrador/servicios-adicionales',
                            'icon' => 'fas fa-exchange-alt',
                            'can' => 'servicios-adicionales.index',
                        ],
                    ],
                ],
                [
                    'text' => 'Personal',
                    'icon' => 'fas fa-users',
                    'can' => 'admin-only-menu',
                    'submenu' => [
                        [
                            'text' => 'Personal AGBC',
                            'url' => 'users',
                            'icon' => 'fas fa-user',
                        ],
                        [
                            'text' => 'Personal IPS',
                            'url' => 'administrador/personal-ips',
                            'icon' => 'fas fa-users',
                            'can' => 'admin-only-menu',
                            'active' => ['administrador/personal-ips'],
                        ],
                        [
                            'text' => 'Clientes DELIVERY EXPRESS',
                            'url' => 'clientes-admin',
                            'icon' => 'fas fa-address-book',
                            'active' => ['clientes-admin*'],
                        ],
                        [
                            'text' => 'Roles',
                            'url' => 'roles',
                            'icon' => 'fas fa-users-cog',
                        ],
                    ],
                ],
                [
                    'text' => 'Internacional',
                    'icon' => 'fas fa-globe-americas',
                    'can' => 'admin-only-menu',
                    'submenu' => [
                        [
                            'text' => 'IPS',
                            'url' => 'ips',
                            'icon' => 'fas fa-globe-americas',
                            'can' => 'ips.index',
                        ],
                        [
                            'text' => 'Vinculacion IPS',
                            'url' => 'users/ips-links',
                            'icon' => 'fas fa-link',
                        ],
                    ],
                ],
                [
                    'text' => 'APIS',
                    'url' => '/configuracion/apis',
                    'icon' => 'fas fa-key',
                    'required_parent_can' => 'admin-only-menu',
                ],
                [
                    'text' => 'Registros de APIs',
                    'url' => 'administrador/registros-apis',
                    'icon' => 'fas fa-book',
                    'can' => 'admin-only-menu',
                    'active' => ['administrador/registros-apis*'],
                ],
                [
                    'text' => 'Cargado de ventanas',
                    'url' => 'administrador/cargado-ventanas',
                    'icon' => 'fas fa-stopwatch',
                    'can' => 'admin-only-menu',
                    'active' => ['administrador/cargado-ventanas'],
                ],
                [
                    'text' => 'Envío de correo',
                    'icon' => 'fas fa-envelope',
                    'can' => 'admin-only-menu',
                    'submenu' => [
                        [
                            'text' => 'Contratos',
                            'url' => 'administrador/correo-electronico',
                            'icon' => 'fas fa-file-contract',
                            'active' => ['administrador/correo-electronico'],
                        ],
                        [
                            'text' => 'Cierre diario',
                            'can' => 'admin-only-menu',
                            'url' => 'administrador/correo-electronico/cierre-diario',
                            'icon' => 'fas fa-clipboard-list',
                            'active' => ['administrador/correo-electronico/cierre-diario'],
                        ],
                        [
                            'text' => 'Entregas diarias',
                            'can' => 'admin-only-menu',
                            'route' => 'daily-deliveries-email.index',
                            'icon' => 'fas fa-truck',
                            'active' => ['administrador/correo-electronico/entregas-diarias'],
                        ],
                        [
                            'text' => 'Bitácoras pendientes',
                            'can' => 'admin-only-menu',
                            'route' => 'pending-bitacora-email.index',
                            'icon' => 'fas fa-clipboard-check',
                            'active' => ['administrador/correo-electronico/bitacoras-pendientes'],
                        ],
                        [
                            'text' => 'Pendientes en CARTERO',
                            'can' => 'admin-only-menu',
                            'route' => 'pending-cartero-email.index',
                            'icon' => 'fas fa-box',
                            'active' => ['administrador/correo-electronico/cartero-pendientes'],
                        ],
                    ],
                ],
                [
                    'text' => 'Todos los paquetes',
                    'url' => 'todos-paquetes',
                    'icon' => 'fas fa-layer-group',
                    'required_parent_can' => 'admin-only-menu',
                ],
                [
                    'text' => 'Eventos Administrador',
                    'url' => 'administrador/eventos',
                    'icon' => 'fas fa-history',
                    'can' => 'admin-only-menu',
                ],
            ],
        ],
        [
            'text' => 'Reportes',
            'icon' => 'fas fa-file-pdf',
            'submenu' => [
                [
                    'text' => 'Dashboard',
                    'url' => '/dashboard',
                    'icon' => 'fas fa-tachometer-alt',
                ],
                [
                    'text' => 'Flujo de paquetería',
                    'url' => '/dir-operaciones/flujo-paqueteria',
                    'icon' => 'fas fa-box-open',
                    'can' => 'dashboard.flujo-paqueteria',
                ],
                [
                    'text' => 'Operación regional',
                    'url' => '/reportes/operacion-regional',
                    'icon' => 'fas fa-truck-loading',
                ],
                [
                    'text' => 'Pendientes de entrega',
                    'url' => '/reportes/pendientes-entrega',
                    'icon' => 'fas fa-shipping-fast',
                    'can' => 'reportes.pendientes-entrega',
                ],
                [
                    'text' => 'Entregas',
                    'required_parent_can' => 'dashboard.dir-operaciones',
                    'url' => '/entregas',
                    'icon' => 'fas fa-clipboard-check',
                ],
                [
                    'text' => 'Envíos Oficiales',
                    'required_parent_can' => 'dashboard.dir-operaciones',
                    'url' => '/dir-operaciones/envios-oficiales',
                    'icon' => 'fas fa-stamp',
                ],
                [
                    'text' => 'Movimiento de toda la vida',
                    'url' => '/reportes/movimiento-toda-la-vida',
                    'icon' => 'fas fa-history',
                    'can' => 'reportes.scope',
                ],
                [
                    'text' => 'Ingresos',
                    'can' => 'dashboard.financiera.flujo-cajero',
                    'required_parent_can' => 'dashboard.dir-financiera',
                    'url' => '/dir-financiera/flujo-cajero',
                    'icon' => 'fas fa-cash-register',
                ],
                [
                    'text' => 'Ingresos Ventanillas',
                    'url' => '/dir-financiera/ingresos-ventanillas',
                    'icon' => 'fas fa-cash-register',
                ],
                [
                    'text' => 'Kardex',
                    'url' => '/mis-ventas/kardex',
                    'icon' => 'fas fa-table',
                    'can' => 'mis-ventas.kardex',
                ],
                [
                    'text' => 'Kardex por Sucursal',
                    'url' => '/mis-ventas/kardex-regional',
                    'icon' => 'fas fa-map-marked-alt',
                    'can' => 'mis-ventas.kardex-regional',
                ],
                [
                    'text' => 'Rendimiento Servicios',
                    'required_parent_can' => 'dashboard.dir-comercial',
                    'url' => '/dir-comercial/rendimiento-servicios',
                    'icon' => 'fas fa-chart-pie',
                ],
            ],
        ],
        [
            'text' => 'Admisiones',
            'icon' => 'fas fa-inbox',
            'submenu' => [
                [
                    'text' => 'Crear Admision',
                    'url' => 'paquetes-ems',
                    'icon' => 'fas fa-plus-circle',
                ],
                [
                    'text' => 'Almacen admisiones',
                    'url' => 'paquetes-ems/almacen-admisiones',
                    'icon' => 'fas fa-warehouse',
                ],
                [
                    'text' => 'Nueva Delivery Express',
                    'url' => 'paquetes-ems/solicitudes',
                    'icon' => 'fas fa-file-signature',
                ],
            ],
        ],
        [
            'text' => 'Control de paquetes',
            'icon' => 'fas fa-boxes',
            'submenu' => [
                [
                    'text' => 'Paquetes Delivery Express por Faro',
                    'url' => 'delivery-express/paquetes-faro',
                    'icon' => 'fas fa-boxes',
                    'can' => 'delivery-express.paquetes-faro.index',
                    'active' => ['delivery-express/paquetes-faro*'],
                ],
                [
                    'text' => 'Paquetes Contratos',
                    'url' => 'control-paquetes/contratos',
                    'icon' => 'fas fa-file-contract',
                    'can' => 'control-paquetes.contratos.index',
                    'active' => ['control-paquetes/contratos*'],
                ],
                [
                    'text' => 'Paquetes EMS',
                    'url' => 'control-paquetes/ems',
                    'icon' => 'fas fa-mail-bulk',
                    'can' => 'control-paquetes.ems.index',
                    'active' => ['control-paquetes/ems*'],
                ],
                [
                    'text' => 'Postal Shopper',
                    'url' => 'control-paquetes/postal-shopper',
                    'icon' => 'fas fa-globe-americas',
                    'can' => 'control-paquetes.postal-shopper.index',
                    'active' => ['control-paquetes/postal-shopper*'],
                ],
            ],
        ],
        [
            'text' => 'Paquetes Contratos',
            'icon' => 'fas fa-file-contract',
            'submenu' => [
                [
                    'text' => 'Conciliación',
                    'icon' => 'fas fa-balance-scale',
                    'can' => 'dashboard.conciliacion',
                    'submenu' => [
                        [
                            'text' => 'Facturado',
                            'can' => 'dashboard.conciliacion.facturado',
                            'url' => '/conciliacion/facturado',
                            'icon' => 'fas fa-file-invoice-dollar',
                        ],
                        [
                            'text' => 'Empresas paquetes',
                            'can' => 'dashboard.conciliacion.empresas-paquetes',
                            'url' => '/conciliacion/empresas-paquetes',
                            'icon' => 'fas fa-building',
                        ],
                        [
                            'text' => 'Conciliaciones',
                            'can' => 'dashboard.conciliacion.conciliaciones',
                            'url' => '/conciliacion/conciliaciones',
                            'icon' => 'fas fa-exchange-alt',
                        ],
                    ],
                ],
                [
                    'text' => 'Consulta de Contratos',
                    'icon' => 'fas fa-search',
                    'submenu' => [

                        [
                            'text' => 'Todos los contratos',
                            'url' => 'area-contratos/todos',
                            'icon' => 'fas fa-list',
                        ],
                        [
                            'text' => 'Todos los entregados',
                            'url' => 'area-contratos/entregados',
                            'icon' => 'fas fa-check-circle',
                        ],
                        [
                            'text' => 'Reportes',
                            'url' => 'area-contratos/reportes',
                            'icon' => 'fas fa-file-excel',
                        ],
                        [
                            'text' => 'Contratos escaneados',
                            'url' => 'area-contratos/contratos-escaneados',
                            'icon' => 'fas fa-file-pdf',
                        ],
                    ],
                ],
                [
                    'text' => 'Alertas',
                    'url' => 'alertas-empresa',
                    'icon' => 'fas fa-bell',
                    'can' => 'alertas-empresa.index',
                ],
                [
                    'text' => 'Gestor',
                    'icon' => 'fas fa-briefcase',
                    'submenu' => [
                        [
                            'text' => 'Gestor',
                            'url' => 'paquetes-contrato/gestor',
                            'icon' => 'fas fa-list-check',
                            'can' => 'paquetes-contrato.gestor',
                        ],
                    ],
                ],
                [
                    'text' => 'Recojo Paquetes',
                    'icon' => 'fas fa-hand-holding',
                    'submenu' => [
                        [
                            'text' => 'Almacen contratos',
                            'url' => 'paquetes-contrato/almacen',
                            'icon' => 'fas fa-warehouse',
                        ],
                        [
                            'text' => 'Recoger envios contratos',
                            'url' => 'paquetes-contrato/recoger-envios',
                            'icon' => 'fas fa-inbox',
                        ],
                        [
                            'text' => 'Cartero contratos',
                            'url' => 'paquetes-contrato/cartero',
                            'icon' => 'fas fa-motorcycle',
                        ],
                    ],
                ],
                [
                    'text' => 'Solicitud de Correspondencia',
                    'icon' => 'fas fa-envelope-open-text',
                    'submenu' => [
                        [
                            'text' => 'Crear con tarifa',
                            'url' => 'paquetes-contrato/create-con-tarifa',
                            'icon' => 'fas fa-calculator',
                        ],
                        [
                            'text' => 'Solicitud de Correspondencia',
                            'url' => 'paquetes-contrato',
                            'icon' => 'fas fa-tasks',
                        ],
                        [
                            'text' => 'Todos mis paquetes',
                            'url' => 'paquetes-contrato/mis-paquetes',
                            'icon' => 'fas fa-boxes',
                        ],
                        [
                            'text' => 'Contratos entregados',
                            'url' => 'paquetes-contrato/entregados',
                            'icon' => 'fas fa-check-circle',
                        ],
                    ],
                ],
            ],
        ],
        [
            'text' => 'Paquetes EMS',
            'icon' => 'fas fa-box',
            'submenu' => [
                [
                    'text' => 'Todos los paquetes',
                    'url' => 'paquetes-ems/todos',
                    'icon' => 'fas fa-list',
                    'can' => 'paquetes-ems.todos',
                    'active' => ['paquetes-ems/todos'],
                ],
                [
                    'text' => 'Postal Shopper',
                    'url' => 'internacional/postal-shopper',
                    'icon' => 'fas fa-globe-americas',
                    'can' => 'internacional.postal-shopper',
                    'active' => ['internacional/postal-shopper*'],
                ],
                [
                    'text' => 'ALMACEN EMS',
                    'url' => 'paquetes-ems/almacen',
                    'icon' => 'fas fa-warehouse',
                ],
                [
                    'text' => 'Encargado',
                    'url' => 'paquetes-ems/encargado',
                    'icon' => 'fas fa-user-tie',
                    'can' => 'paquetes-ems.encargado',
                ],
                [
                    'text' => 'VENTANILLA EMS',
                    'url' => 'paquetes-ems/ventanilla',
                    'icon' => 'fas fa-door-open',
                ],
                [
                    'text' => 'Devolver paquetes',
                    'url' => 'paquetes-ems/devolucion',
                    'icon' => 'fas fa-undo',
                ],
                [
                    'text' => 'En transito',
                    'url' => 'paquetes-ems/en-transito',
                    'icon' => 'fas fa-shipping-fast',
                ],
                [
                    'text' => 'Recibir de regional',
                    'url' => 'paquetes-ems/recibir-regional',
                    'icon' => 'fas fa-truck-loading',
                ],
                [
                    'text' => 'Entregados',
                    'url' => 'paquetes-ems/entregados',
                    'icon' => 'fas fa-check-circle',
                ],
                [
                    'text' => 'Devueltos',
                    'url' => 'paquetes-ems/devueltos',
                    'icon' => 'fas fa-reply-all',
                ],
                [
                    'text' => 'Generación de CN',
                    'required_parent_can' => 'dashboard.dir-operaciones',
                    'url' => '/dir-operaciones/generacion-cn',
                    'icon' => 'fas fa-file-alt',
                    'can' => 'dashboard.generacion-cn',
                ],
                [
                    'text' => 'Factura Transporte',
                    'url' => '/bitacoras',
                    'icon' => 'fas fa-book',
                ],
                [
                    'text' => 'Malencaminados',
                    'url' => '/malencaminados',
                    'icon' => 'fas fa-random',
                    'can' => 'malencaminados.index',
                ],
                [
                    'text' => 'Marbetes',
                    'required_parent_can' => 'dashboard.dir-operaciones',
                    'url' => '/dir-operaciones/marbetes',
                    'icon' => 'fas fa-tags',
                    'can' => 'dashboard.marbetes',
                ],
                [
                    'text' => 'Reimprimir CN-33',
                    'required_parent_can' => 'dashboard.dir-operaciones',
                    'url' => '/dir-operaciones/reimprimir-cn33',
                    'icon' => 'fas fa-file-excel',
                ],
            ],
        ],
        [
            'text' => 'Internacional',
            'icon' => 'fas fa-globe-americas',
            'can' => 'internacional.menu',
            'active' => ['internacional/*'],
            'submenu' => [
                [
                    'text' => 'Mi Almacén',
                    'icon' => 'fas fa-warehouse',
                    'can' => [
                        'internacional.menu.mi-almacen.recibir-destino',
                        'internacional.menu.mi-almacen.por-entregar',
                    ],
                    'active' => ['internacional/almacen/por-entregar*', 'internacional/recepcion-oficina*'],
                    'submenu' => [
                        [
                            'text' => 'Recibir paquetes en destino',
                            'url' => 'internacional/recepcion-oficina',
                            'icon' => 'fas fa-box',
                            'can' => 'internacional.menu.mi-almacen.recibir-destino',
                            'active' => ['internacional/recepcion-oficina*'],
                        ],
                        [
                            'text' => 'Por entregar',
                            'url' => 'internacional/almacen/por-entregar',
                            'icon' => 'fas fa-box-open',
                            'can' => 'internacional.menu.mi-almacen.por-entregar',
                            'active' => ['internacional/almacen/por-entregar*'],
                        ],
                    ],
                ],
                [
                    'text' => 'Mis paquetes',
                    'icon' => 'fas fa-user-circle',
                    'can' => [
                        'internacional.menu.mis-paquetes.asignados-a-mi',
                        'internacional.menu.mis-paquetes.entregados-por-mi',
                    ],
                    'active' => ['internacional/almacen/asignados-a-mi*', 'internacional/almacen/entregados-por-mi*'],
                    'submenu' => [
                        [
                            'text' => 'Asignados a mí',
                            'url' => 'internacional/almacen/asignados-a-mi',
                            'icon' => 'fas fa-motorcycle',
                            'can' => 'internacional.menu.mis-paquetes.asignados-a-mi',
                            'active' => ['internacional/almacen/asignados-a-mi*'],
                        ],
                        [
                            'text' => 'Entregados por mí',
                            'url' => 'internacional/almacen/entregados-por-mi',
                            'icon' => 'fas fa-user-check',
                            'can' => 'internacional.menu.mis-paquetes.entregados-por-mi',
                            'active' => ['internacional/almacen/entregados-por-mi'],
                        ],
                    ],
                ],
                [
                    'text' => 'Recibir y abrir saca',
                    'url' => 'internacional/sacas/recibir',
                    'icon' => 'fas fa-inbox',
                    'can' => 'internacional.menu.recibir-abrir-saca',
                    'active' => ['internacional/sacas/*', 'internacional/recepcion-cambio*'],
                ],
                [
                    'text' => 'Clasificar y despachar',
                    'url' => 'internacional/despacho-nacional',
                    'icon' => 'fas fa-route',
                    'can' => 'internacional.menu.clasificar-despachar',
                    'active' => ['internacional/despacho-nacional*', 'internacional/saca-nacional*'],
                ],
                [
                    'text' => 'Rezago y devoluciones',
                    'url' => 'internacional/rezago',
                    'icon' => 'fas fa-archive',
                    'can' => 'internacional.menu.rezago-devoluciones',
                    'active' => ['internacional/rezago*'],
                ],
                [
                    'text' => 'Todos los paquetes',
                    'url' => 'internacional/todos',
                    'icon' => 'fas fa-boxes',
                    'can' => 'internacional.menu.todos-paquetes',
                    'active' => ['internacional/todos*'],
                ],
                [
                    'text' => 'Entregados en la oficina',
                    'url' => 'internacional/almacen/entregados',
                    'icon' => 'fas fa-check-circle',
                    'can' => 'internacional.menu.entregados-oficina',
                    'active' => ['internacional/almacen/entregados'],
                ],
                [
                    'text' => 'Postal Shopper',
                    'url' => 'internacional/postal-shopper',
                    'icon' => 'fas fa-box',
                    'can' => 'internacional.postal-shopper',
                    'active' => ['internacional/postal-shopper*'],
                ],
            ],
        ],
        /*
         * Ocultos del menú lateral para todos los roles.
        [
            'text' => 'Paquetes Certificados',
            'icon' => 'fas fa-certificate',
            'submenu' => [
                [
                    'text' => 'Todos los Paquetes',
                    'url' => 'paquetes-certificados/todos',
                    'icon' => 'fas fa-boxes',
                ],
                [
                    'text' => 'Almacen',
                    'url' => 'paquetes-certificados/almacen',
                    'icon' => 'fas fa-warehouse',
                ],
                [
                    'text' => 'Inventario',
                    'url' => 'paquetes-certificados/inventario',
                    'icon' => 'fas fa-clipboard-list',
                ],
                [
                    'text' => 'Rezago',
                    'url' => 'paquetes-certificados/rezago',
                    'icon' => 'fas fa-archive',
                ],
            ],
        ],
        [
            'text' => 'Paquetes Ordinarios',
            'icon' => 'fas fa-box-open',
            'submenu' => [
                [
                    'text' => 'Todos los paquetes',
                    'url' => 'paquetes-ordinarios/todos',
                    'icon' => 'fas fa-list',
                ],
                [
                    'text' => 'Clasificacion',
                    'url' => 'paquetes-ordinarios',
                    'icon' => 'fas fa-layer-group',
                ],
                [
                    'text' => 'Despacho',
                    'url' => 'paquetes-ordinarios/despacho',
                    'icon' => 'fas fa-shipping-fast',
                ],
                [
                    'text' => 'Almacen',
                    'url' => 'paquetes-ordinarios/almacen',
                    'icon' => 'fas fa-warehouse',
                ],
                [
                    'text' => 'Entregado',
                    'url' => 'paquetes-ordinarios/entregado',
                    'icon' => 'fas fa-check-circle',
                ],
                [
                    'text' => 'Rezago',
                    'url' => 'paquetes-ordinarios/rezago',
                    'icon' => 'fas fa-archive',
                ],
            ],
        ],
        */
        [
            'text' => 'INDICADORES',
            'icon' => 'fas fa-chart-pie',
            'submenu' => [
                [
                    'text' => 'INDICADOR CONTRATOS',
                    'icon' => 'fas fa-file-contract',
                    'submenu' => [
                        [
                            'text' => 'ENTREGADOS',
                            'url' => 'indicadores/contratos/entregados',
                            'icon' => 'fas fa-check-circle',
                        ],
                        [
                            'text' => 'INVENTARIO',
                            'url' => 'indicadores/contratos/inventario',
                            'icon' => 'fas fa-boxes',
                        ],
                    ],
                ],
                [
                    'text' => 'INDICADOR EMS',
                    'icon' => 'fas fa-box',
                    'submenu' => [
                        [
                            'text' => 'ENTREGADOS',
                            'url' => 'indicadores/ems/entregados',
                            'icon' => 'fas fa-check-circle',
                        ],
                        [
                            'text' => 'INVENTARIO',
                            'url' => 'indicadores/ems/inventario',
                            'icon' => 'fas fa-boxes',
                        ],
                    ],
                ],
                [
                    'text' => 'INDICADOR CERTIFICADOS',
                    'icon' => 'fas fa-certificate',
                    'submenu' => [
                        [
                            'text' => 'ENTREGADOS',
                            'url' => 'indicadores/certificados/entregados',
                            'icon' => 'fas fa-check-circle',
                        ],
                        [
                            'text' => 'INVENTARIO',
                            'url' => 'indicadores/certificados/inventario',
                            'icon' => 'fas fa-boxes',
                        ],
                    ],
                ],
                [
                    'text' => 'INDICADOR ORDINARIOS',
                    'icon' => 'fas fa-box-open',
                    'submenu' => [
                        [
                            'text' => 'ENTREGADOS',
                            'url' => 'indicadores/ordinarios/entregados',
                            'icon' => 'fas fa-check-circle',
                        ],
                        [
                            'text' => 'INVENTARIO',
                            'url' => 'indicadores/ordinarios/inventario',
                            'icon' => 'fas fa-boxes',
                        ],
                    ],
                ],
            ],
        ],
        [
            'text' => 'Despachos',
            'icon' => 'fas fa-shipping-fast',
            'submenu' => [
                [
                    'text' => 'Despachos Abiertos',
                    'url' => 'despachos/abiertos',
                    'icon' => 'fas fa-folder-open',
                ],
                [
                    'text' => 'Despachos Expedicion',
                    'url' => 'despachos/expedicion',
                    'icon' => 'fas fa-paper-plane',
                ],
                [
                    'text' => 'Despachos Admitidos',
                    'url' => 'despachos/admitidos',
                    'icon' => 'fas fa-check-circle',
                ],
                [
                    'text' => 'Todas los Despachos',
                    'url' => 'despachos/todos',
                    'icon' => 'fas fa-list',
                ],
                [
                    'text' => 'Todas las Sacas',
                    'url' => 'sacas',
                    'icon' => 'fas fa-suitcase',
                ],
            ],
        ],
        [
            'text' => 'Carteros',
            'icon' => 'fas fa-truck',
            'submenu' => [
                [
                    'text' => 'Distribucion',
                    'url' => 'carteros/distribucion',
                    'icon' => 'fas fa-route',
                ],
                [
                    'text' => 'Asignados',
                    'url' => 'carteros/asignados',
                    'icon' => 'fas fa-check-circle',
                ],
                [
                    'text' => 'Cartero',
                    'url' => 'carteros/cartero',
                    'icon' => 'fas fa-user-check',
                ],
                [
                    'text' => 'Devolucion',
                    'url' => 'carteros/devolucion',
                    'icon' => 'fas fa-undo',
                ],
                [
                    'text' => 'Domicilio',
                    'url' => 'carteros/domicilio',
                    'icon' => 'fas fa-home',
                ],
            ],
        ],
        [
            'text' => 'Gestiones',
            'icon' => 'fas fa-clipboard-list',
            'submenu' => [
                [
                    'text' => 'Bitacora',
                    'icon' => 'fas fa-book',
                    'submenu' => [
                        [
                            'text' => 'Marcas',
                            'url' => '/livewire/vehicle-brands',
                            'icon' => 'fas fa-tags',
                        ],
                        [
                            'text' => 'Vehiculos',
                            'url' => '/livewire/vehicles',
                            'icon' => 'fas fa-truck',
                        ],
                        [
                            'text' => 'Conductores',
                            'url' => '/livewire/drivers',
                            'icon' => 'fas fa-id-card',
                        ],
                        [
                            'text' => 'Asignaciones',
                            'url' => '/livewire/vehicle-assignments',
                            'icon' => 'fas fa-link',
                        ],
                        [
                            'text' => 'Bitacora Vehicular',
                            'url' => '/livewire/vehicle-logs',
                            'icon' => 'fas fa-book',
                        ],
                        [
                            'text' => 'Mapa en tiempo real',
                            'url' => '/livewire/map',
                            'icon' => 'fas fa-map-marked-alt',
                        ],
                    ],
                ],
                [
                    'text' => 'Mantenimiento',
                    'icon' => 'fas fa-tools',
                    'submenu' => [
                        [
                            'text' => 'Programacion de mantenimientos',
                            'url' => '/livewire/maintenance-types',
                            'icon' => 'fas fa-list',
                        ],
                        [
                            'text' => 'Solicitud de mantenimiento',
                            'url' => '/livewire/maintenance-appointments',
                            'icon' => 'fas fa-calendar-plus',
                        ],
                        [
                            'text' => 'Calendario',
                            'url' => '/livewire/maintenance-calendar',
                            'icon' => 'fas fa-calendar-alt',
                        ],
                        [
                            'text' => 'Alerta',
                            'url' => '/livewire/maintenance-alerts',
                            'icon' => 'fas fa-bell',
                        ],
                        [
                            'text' => 'Registro',
                            'url' => '/livewire/maintenance-logs',
                            'icon' => 'fas fa-tools',
                        ],
                        [
                            'text' => 'Incentivos',
                            'url' => '/livewire/maintenance-incentives',
                            'icon' => 'fas fa-star',
                            'can' => 'livewire.maintenance-incentives',
                        ],
                        [
                            'text' => 'Talleres',
                            'url' => '/livewire/workshops',
                            'icon' => 'fas fa-warehouse',
                        ],
                    ],
                ],
                [
                    'text' => 'Gasolina',
                    'url' => '/livewire/fuel-logs',
                    'icon' => 'fas fa-gas-pump',
                ],
            ],
        ],
        [
            'text' => 'Eventos',
            'icon' => 'fas fa-calendar-alt',
            'submenu' => [
                [
                    'text' => 'Performance',
                    'url' => 'performance',
                    'icon' => 'fas fa-chart-bar',
                ],
                [
                    'text' => 'Eventos SIOP',
                    'url' => 'eventos-siop',
                    'icon' => 'fas fa-layer-group',
                ],
                [
                    'text' => 'Eventos UPU',
                    'url' => 'eventos',
                    'icon' => 'fas fa-globe',
                ],
                [
                    'text' => 'Eventos EMS',
                    'url' => 'eventos-ems',
                    'icon' => 'fas fa-shipping-fast',
                ],
                [
                    'text' => 'Eventos Certificado',
                    'url' => 'eventos-certi',
                    'icon' => 'fas fa-certificate',
                ],
                [
                    'text' => 'Eventos Ordinario',
                    'url' => 'eventos-ordi',
                    'icon' => 'fas fa-box-open',
                ],
                [
                    'text' => 'Eventos Expediciones',
                    'url' => 'eventos-despacho',
                    'icon' => 'fas fa-plane-departure',
                ],
                [
                    'text' => 'Eventos Contratos',
                    'url' => 'eventos-contrato',
                    'icon' => 'fas fa-file-contract',
                ],
                [
                    'text' => 'Eventos Postal Shopper',
                    'url' => 'eventos-postal-shopper',
                    'icon' => 'fas fa-globe-americas',
                ],
                [
                    'text' => 'EVENTOS IPS',
                    'url' => 'eventos-ips',
                    'icon' => 'fas fa-satellite-dish',
                ],
                [
                    'text' => 'Eventos Delivery Express',
                    'url' => 'eventos-tiktoker',
                    'icon' => 'fas fa-hashtag',
                ],
                [
                    'text' => 'Eventos Auditoria',
                    'url' => 'eventos-auditoria',
                    'icon' => 'fas fa-history',
                ],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Menu Filters
    |--------------------------------------------------------------------------
    |
    | Here we can modify the menu filters of the admin panel.
    |
    | For detailed instructions you can look the menu filters section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Menu-Configuration
    |
    */

    'filters' => [
        PanelContextFilter::class,
        RoutePermissionFilter::class,
        GateFilter::class,
        MaintenanceAlertBadgeFilter::class,
        HrefFilter::class,
        SearchFilter::class,
        ActiveFilter::class,
        ClassesFilter::class,
        LangFilter::class,
        DataFilter::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Plugins Initialization
    |--------------------------------------------------------------------------
    |
    | Here we can modify the plugins used inside the admin panel.
    |
    | For detailed instructions you can look the plugins section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Plugins-Configuration
    |
    */

    'plugins' => [
        'NavigationReady' => [
            'active' => true,
            'files' => [
                [
                    'type' => 'js',
                    'asset' => true,
                    'location' => 'js/adminlte-navigation.js',
                ],
            ],
        ],
        'CustomTheme' => [
            'active' => true,
            'files' => [
                [
                    'type' => 'css',
                    'asset' => true,
                    'location' => 'css/adminlte-custom.css',
                ],
                [
                    'type' => 'css',
                    'asset' => true,
                    'location' => 'css/gestiones-adminlte.css',
                ],
            ],
        ],
        'AclUi' => [
            'active' => true,
            'files' => [
                [
                    'type' => 'js',
                    'asset' => true,
                    'location' => 'js/bolivian-number.js',
                ],
                [
                    'type' => 'js',
                    'asset' => true,
                    'location' => 'js/acl-ui.js',
                ],
            ],
        ],
        'Datatables' => [
            'active' => false,
            'files' => [
                [
                    'type' => 'js',
                    'asset' => false,
                    'location' => '//cdn.datatables.net/1.10.19/js/jquery.dataTables.min.js',
                ],
                [
                    'type' => 'js',
                    'asset' => false,
                    'location' => '//cdn.datatables.net/1.10.19/js/dataTables.bootstrap4.min.js',
                ],
                [
                    'type' => 'css',
                    'asset' => false,
                    'location' => '//cdn.datatables.net/1.10.19/css/dataTables.bootstrap4.min.css',
                ],
            ],
        ],
        'Select2' => [
            'active' => false,
            'files' => [
                [
                    'type' => 'js',
                    'asset' => false,
                    'location' => '//cdnjs.cloudflare.com/ajax/libs/select2/4.0.3/js/select2.min.js',
                ],
                [
                    'type' => 'css',
                    'asset' => false,
                    'location' => '//cdnjs.cloudflare.com/ajax/libs/select2/4.0.3/css/select2.css',
                ],
            ],
        ],
        'Chartjs' => [
            'active' => false,
            'files' => [
                [
                    'type' => 'js',
                    'asset' => false,
                    'location' => '//cdnjs.cloudflare.com/ajax/libs/Chart.js/2.7.0/Chart.bundle.min.js',
                ],
            ],
        ],
        'Sweetalert2' => [
            'active' => false,
            'files' => [
                [
                    'type' => 'js',
                    'asset' => false,
                    'location' => '//cdn.jsdelivr.net/npm/sweetalert2@8',
                ],
            ],
        ],
        'Pace' => [
            'active' => false,
            'files' => [
                [
                    'type' => 'css',
                    'asset' => false,
                    'location' => '//cdnjs.cloudflare.com/ajax/libs/pace/1.0.2/themes/blue/pace-theme-center-radar.min.css',
                ],
                [
                    'type' => 'js',
                    'asset' => false,
                    'location' => '//cdnjs.cloudflare.com/ajax/libs/pace/1.0.2/pace.min.js',
                ],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | IFrame
    |--------------------------------------------------------------------------
    |
    | Here we change the IFrame mode configuration. Note these changes will
    | only apply to the view that extends and enable the IFrame mode.
    |
    | For detailed instructions you can look the iframe mode section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/IFrame-Mode-Configuration
    |
    */

    'iframe' => [
        'default_tab' => [
            'url' => null,
            'title' => null,
        ],
        'buttons' => [
            'close' => true,
            'close_all' => true,
            'close_all_other' => true,
            'scroll_left' => true,
            'scroll_right' => true,
            'fullscreen' => true,
        ],
        'options' => [
            'loading_screen' => 1000,
            'auto_show_new_tab' => true,
            'use_navbar_items' => true,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Livewire
    |--------------------------------------------------------------------------
    |
    | Here we can enable the Livewire support.
    |
    | For detailed instructions you can look the livewire here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Other-Configuration
    |
    */

    'livewire' => false,
];

// Ordena el menú del sistema y agrupa Indicadores dentro de Reportes.
$reportesIndex = null;
$reportesAgrupados = [];
$elementosMover = ['INDICADORES'];

foreach ($config['menu'] as $index => $item) {
    $texto = (string) ($item['text'] ?? '');

    if ($texto === 'Reportes') {
        $reportesIndex = $index;
    }

    if (in_array($texto, $elementosMover, true)) {
        $reportesAgrupados[] = $item;
    }
}

if ($reportesIndex !== null && $reportesAgrupados !== []) {
    $config['menu'][$reportesIndex]['submenu'] = array_merge(
        $config['menu'][$reportesIndex]['submenu'] ?? [],
        $reportesAgrupados
    );

    $config['menu'] = array_values(array_filter(
        $config['menu'],
        static function (array $item) use ($elementosMover): bool {
            return ! in_array((string) ($item['text'] ?? ''), $elementosMover, true);
        }
    ));
}

$sortMenuItems = static function (array $items, bool $preserveOrder = false) use (&$sortMenuItems): array {
    foreach ($items as &$item) {
        if (isset($item['submenu']) && is_array($item['submenu'])) {
            $item['submenu'] = $sortMenuItems(
                $item['submenu'],
                in_array(($item['text'] ?? null), [
                    'Internacional',
                    'Recibir y abrir saca',
                    'Clasificar y despachar',
                ], true)
            );
        }
    }
    unset($item);

    if ($preserveOrder) {
        return array_values($items);
    }

    $sortKey = static function (array $item): string {
        $label = (string) ($item['text'] ?? $item['header'] ?? '');
        $asciiLabel = strtr($label, [
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N',
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        ]);

        return strtolower($asciiLabel);
    };

    usort($items, static fn (array $left, array $right): int => $sortKey($left) <=> $sortKey($right));

    return array_values($items);
};

$systemHeaderIndex = null;
foreach ($config['menu'] as $index => $item) {
    if (($item['header'] ?? null) === 'SISTEMA DE INFORMACION') {
        $systemHeaderIndex = $index;
        break;
    }
}

if ($systemHeaderIndex !== null) {
    $systemItems = array_slice($config['menu'], $systemHeaderIndex + 1);
    $config['menu'] = array_merge(
        array_slice($config['menu'], 0, $systemHeaderIndex + 1),
        $sortMenuItems($systemItems)
    );
}

return $config;
