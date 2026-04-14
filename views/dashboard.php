<?php
require_once __DIR__ . '/../backend/config/db.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../index.php');
    exit;
}

// Generación de CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Cabeceras Anti-Hackeo
header("X-Frame-Options: DENY");
header("X-XSS-Protection: 1; mode=block");
header("X-Content-Type-Options: nosniff");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SaaS Empresas | FoxLab</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
    <script>
        // Token CSRF API Security
        window.csrfToken = "<?= $_SESSION['csrf_token'] ?>";
        window.userId = "<?= $_SESSION['admin_id'] ?? '0' ?>";
        // RBAC Context
        window.userRole = "<?= (($_SESSION['admin_username'] ?? '') === 'admin') ? 'superadmin' : ($_SESSION['admin_role'] ?? 'subadmin') ?>";
        window.userPerms = <?= json_encode($_SESSION['admin_perms'] ?? []) ?>;

        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: { darkbg: '#0f172a', darkcard: '#1e293b', darksidebar: '#020617' },
                    width: { '20': '5rem', '64': '16rem' }
                }
            }
        }
    </script>
    
    <style>
        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background-color: rgba(156, 163, 175, 0.5); border-radius: 20px; }
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;700&display=swap');
        body { font-family: 'Inter', sans-serif; }
        
        /* Control de Vistas */
        .view-section { display: none; }
        .view-section.active { display: block; }
        .rbac-hidden { display: none !important; }
        
        /* Transición suave para el sidebar */
        #sidebar { transition: transform 0.3s ease-in-out; }
    </style>
</head>

<body class="bg-slate-50 text-slate-800 dark:bg-darkbg dark:text-slate-200 theme-transition">

    <div class="flex h-screen overflow-hidden relative">
        <aside id="sidebar" class="fixed md:static inset-y-0 left-0 z-30 bg-white dark:bg-darksidebar border-r border-slate-200 dark:border-slate-800 flex flex-col shadow-xl flex-shrink-0 w-64 h-full overflow-hidden">
            <div class="h-16 flex items-center border-b border-slate-100 dark:border-slate-800 px-6">
                <h1 class="font-bold text-lg tracking-tight text-slate-800 dark:text-slate-100">FoxLab SaaS</h1>
            </div>
            <!-- NAVIGATION -->
            <nav class="flex-1 py-4 overflow-y-auto custom-scrollbar">
                
                <!-- HELPDESK MASTER GROUP -->
                <div id="nav-master-helpdesk" class="rbac-hidden mb-3 border-b border-slate-100 dark:border-slate-800 pb-2">
                    <button onclick="window.toggleNav('helpdesk')" class="w-full flex items-center justify-between px-6 py-3 hover:bg-slate-50 dark:hover:bg-slate-800/50 transition cursor-pointer">
                        <div class="flex items-center gap-3 font-bold text-lg text-slate-800 dark:text-white"><i class="fas fa-headset text-blue-600"></i> HelpDesk</div>
                        <i id="icon-helpdesk" class="fas fa-chevron-up transition-transform text-slate-400 dark:text-slate-500"></i>
                    </button>

                    <div id="group-helpdesk" class="flex flex-col">
                        <!-- SUBGRUPO 1 -->
                        <button onclick="window.toggleNav('opcsis')" class="w-full flex items-center justify-between pl-10 pr-6 py-2 hover:bg-slate-50 dark:hover:bg-slate-800/50 transition">
                            <span class="font-bold text-[11px] uppercase tracking-widest text-slate-500 dark:text-slate-400">Opciones del Sistema</span>
                            <i id="icon-opcsis" class="fas fa-chevron-up text-xs transition-transform text-slate-400"></i>
                        </button>
                        <div id="group-opcsis" class="flex flex-col space-y-1 mb-2">
                            <a href="javascript:void(0)" onclick="window.cambiarVista('empresas')" id="nav-empresas" class="nav-btn rbac-hidden flex items-center h-10 border-l-4 border-blue-600 bg-blue-50 dark:bg-slate-800/80 text-blue-700 dark:text-blue-400 pl-14 transition-all">
                                <i class="fas fa-building w-6 text-center mr-2"></i>
                                <span class="font-medium text-sm">Directorio Empresas</span>
                            </a>
                            <a href="javascript:void(0)" onclick="window.cambiarVista('solicitudes')" id="nav-solicitudes" class="nav-btn rbac-hidden flex items-center justify-between h-10 border-l-4 border-transparent text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 pl-14 pr-4 transition-all">
                                <div class="flex items-center">
                                    <i class="fas fa-clipboard-list w-6 text-center mr-2"></i>
                                    <span class="font-medium text-sm">Solicitudes</span>
                                </div>
                                <span id="leads-badge" style="display:none;" class="bg-red-500 text-white text-[10px] font-bold px-2 py-0.5 rounded-full shadow-sm">0</span>
                            </a>
                            <a href="javascript:void(0)" onclick="window.cambiarVista('licencias')" id="nav-licencias" class="nav-btn rbac-hidden flex items-center h-10 border-l-4 border-transparent text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 pl-14 transition-all">
                                <i class="fas fa-key w-6 text-center mr-2"></i>
                                <span class="font-medium text-sm">Licencias</span>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- SAAS MASTER GROUP -->
                <div id="nav-master-saas" class="rbac-hidden mb-3 border-b border-slate-100 dark:border-slate-800 pb-2">
                    <button onclick="window.toggleNav('saas_master')" class="w-full flex items-center justify-between px-6 py-3 hover:bg-slate-50 dark:hover:bg-slate-800/50 transition cursor-pointer">
                        <div class="flex items-center gap-3 font-bold text-lg text-slate-800 dark:text-white"><i class="fas fa-cloud text-indigo-600"></i> SaaS</div>
                        <i id="icon-saas_master" class="fas fa-chevron-up transition-transform text-slate-400 dark:text-slate-500"></i>
                    </button>

                    <div id="group-saas_master" class="flex flex-col">
                        <!-- SUBGRUPO SAAS -->
                        <button onclick="window.toggleNav('saas_opc')" class="w-full flex items-center justify-between pl-10 pr-6 py-2 hover:bg-slate-50 dark:hover:bg-slate-800/50 transition">
                            <span class="font-bold text-[11px] uppercase tracking-widest text-slate-500 dark:text-slate-400">Opciones Sistema SaaS</span>
                            <i id="icon-saas_opc" class="fas fa-chevron-up text-xs transition-transform text-slate-400"></i>
                        </button>
                        <div id="group-saas_opc" class="flex flex-col space-y-1 mb-2">
                            <a href="javascript:void(0)" onclick="window.cambiarVista('usuarios')" id="nav-usuarios" class="nav-btn rbac-hidden flex items-center h-10 border-l-4 border-transparent text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 pl-14 transition-all">
                                <i class="fas fa-users-cog w-6 text-center mr-2"></i>
                                <span class="font-medium text-sm">Administradores</span>
                            </a>
                        </div>

                        <!-- REGISTROS DEL SISTEMA (MOVIDO A SAAS) -->
                        <button onclick="window.toggleNav('logs')" class="w-full flex items-center justify-between pl-10 pr-6 py-2 hover:bg-slate-50 dark:hover:bg-slate-800/50 transition">
                            <span class="font-bold text-[11px] uppercase tracking-widest text-slate-500 dark:text-slate-400">Registros del Sistema</span>
                            <i id="icon-logs" class="fas fa-chevron-up text-xs transition-transform text-slate-400"></i>
                        </button>
                        <div id="group-logs" class="flex flex-col space-y-1 mb-2">
                            <a href="javascript:void(0)" onclick="window.cambiarVista('auditoria')" id="nav-auditoria" class="nav-btn rbac-hidden flex items-center h-10 border-l-4 border-transparent text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 pl-14 transition-all">
                                <i class="fas fa-shield-alt w-6 text-center mr-2 text-red-500"></i>
                                <span class="font-medium text-sm">Auditoría FBI</span>
                            </a>
                            <a href="javascript:void(0)" onclick="window.cambiarVista('conexiones')" id="nav-conexiones" class="nav-btn rbac-hidden flex items-center h-10 border-l-4 border-transparent text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 pl-14 transition-all">
                                <i class="fas fa-network-wired w-6 text-center mr-2 text-blue-500"></i>
                                <span class="font-medium text-sm">Conexiones Activas</span>
                            </a>
                            <a href="javascript:void(0)" onclick="window.cambiarVista('accesos')" id="nav-accesos" class="nav-btn rbac-hidden flex items-center h-10 border-l-4 border-transparent text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 pl-14 transition-all">
                                <i class="fas fa-sign-in-alt w-6 text-center mr-2 text-emerald-500"></i>
                                <span class="font-medium text-sm">Intentos de Acceso</span>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- IFIX MASTER GROUP -->
                <div id="nav-master-ifix" class="rbac-hidden">
                    <button onclick="window.toggleNav('ifix')" class="w-full flex items-center justify-between px-6 py-3 hover:bg-slate-50 dark:hover:bg-slate-800/50 transition cursor-pointer">
                        <div class="flex items-center gap-3 font-bold text-lg text-slate-800 dark:text-white"><i class="fas fa-wrench text-orange-500"></i> iFix</div>
                        <i id="icon-ifix" class="fas fa-chevron-up transition-transform text-slate-400 dark:text-slate-500"></i>
                    </button>

                    <div id="group-ifix" class="flex flex-col">
                        <!-- SUBGRUPO 1: OPCIONES SISTEMA -->
                        <button onclick="window.toggleNav('ifix_opcsis')" class="w-full flex items-center justify-between pl-10 pr-6 py-2 hover:bg-slate-50 dark:hover:bg-slate-800/50 transition">
                            <span class="font-bold text-[11px] uppercase tracking-widest text-slate-500 dark:text-slate-400">Opciones Sistema</span>
                            <i id="icon-ifix_opcsis" class="fas fa-chevron-up text-xs transition-transform text-slate-400"></i>
                        </button>
                        <div id="group-ifix_opcsis" class="flex flex-col space-y-1 mb-2">
                            <a href="javascript:void(0)" onclick="window.cambiarVista('ifix_dev_tipos')" id="nav-ifix_grp_dev" class="nav-btn rbac-hidden flex items-center h-10 border-l-4 border-transparent text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 pl-14 transition-all">
                                <i class="fas fa-laptop-code w-6 text-center mr-2"></i>
                                <span class="font-medium text-sm">Catálogo de Desarrollo</span>
                            </a>
                            <a href="javascript:void(0)" onclick="window.cambiarVista('ifix_maint_equipos')" id="nav-ifix_grp_maint" class="nav-btn rbac-hidden flex items-center h-10 border-l-4 border-transparent text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 pl-14 transition-all">
                                <i class="fas fa-desktop w-6 text-center mr-2"></i>
                                <span class="font-medium text-sm">Catálogo Mantenimiento</span>
                            </a>
                            <a href="javascript:void(0)" onclick="window.cambiarVista('ifix_rep_marcas')" id="nav-ifix_grp_rep" class="nav-btn rbac-hidden flex items-center h-10 border-l-4 border-transparent text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 pl-14 transition-all">
                                <i class="fas fa-tools w-6 text-center mr-2"></i>
                                <span class="font-medium text-sm">Inventario Reparaciones</span>
                            </a>
                        </div>

                        <!-- SUBGRUPO 2: RECIBIDOS -->
                        <button onclick="window.toggleNav('ifix_leads')" class="w-full flex items-center justify-between pl-10 pr-6 py-2 hover:bg-slate-50 dark:hover:bg-slate-800/50 transition">
                            <span class="font-bold text-[11px] uppercase tracking-widest text-slate-500 dark:text-slate-400">Leads (Bandejas)</span>
                            <i id="icon-ifix_leads" class="fas fa-chevron-up text-xs transition-transform text-slate-400"></i>
                        </button>
                        <div id="group-ifix_leads" class="flex flex-col space-y-1">
                            <a href="javascript:void(0)" onclick="window.cambiarVista('ifix_leads_cotizaciones')" id="nav-ifix_leads_cotizaciones" class="nav-btn rbac-hidden flex items-center h-10 border-l-4 border-transparent text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 pl-14 transition-all">
                                <i class="fas fa-file-invoice-dollar w-6 text-center mr-2 text-orange-500"></i>
                                <span class="font-medium text-sm">Cotizaciones iFix</span>
                            </a>
                            <a href="javascript:void(0)" onclick="window.cambiarVista('ifix_leads_reciclaje')" id="nav-ifix_leads_reciclaje" class="nav-btn rbac-hidden flex items-center h-10 border-l-4 border-transparent text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 pl-14 transition-all">
                                <i class="fas fa-recycle w-6 text-center mr-2 text-emerald-500"></i>
                                <span class="font-medium text-sm">Plan Reciclaje</span>
                            </a>
                        </div>
                    </div>
                </div>

            </nav>
        </aside>

        <div class="flex-1 flex flex-col overflow-hidden relative w-full">
            <header class="h-16 bg-white dark:bg-darkcard shadow-sm flex items-center justify-between px-4 md:px-8 z-10 border-b border-slate-100 dark:border-slate-700">
                <div class="flex items-center gap-4">
                    <button onclick="window.toggleSidebar()" class="p-2 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300">
                        <i class="fas fa-bars text-xl"></i>
                    </button>
                    <h2 id="header-title" class="text-lg md:text-xl font-semibold">Gestión de Empresas</h2>
                </div>
                <div class="flex items-center gap-4">
                    <button id="theme-toggle" class="p-2 rounded-full text-slate-500 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700 focus:outline-none transition">
                        <i id="theme-icon" class="fas fa-moon text-lg"></i>
                    </button>
                    <a href="../backend/auth/logout.php" class="p-2 rounded-full text-slate-500 hover:bg-red-50 hover:text-red-600 dark:text-slate-300 dark:hover:bg-red-900/30 dark:hover:text-red-400 focus:outline-none transition" title="Cerrar sesión">
                        <i class="fas fa-sign-out-alt text-lg"></i>
                    </a>
                </div>
            </header>

            <main class="flex-1 overflow-x-hidden overflow-y-auto bg-slate-50 dark:bg-darkbg p-4 md:p-8 relative">
                
                <!-- VISTA: SIN ACCESO (Oculta por defecto) -->
                <div id="view-no-access" class="view-section flex flex-col items-center justify-center text-center p-12 bg-white dark:bg-darkcard rounded-2xl shadow-xl border border-slate-100 dark:border-slate-700 min-h-[400px]">
                    <div class="w-20 h-20 bg-orange-100 dark:bg-orange-900/30 text-orange-600 dark:text-orange-400 rounded-full flex items-center justify-center mb-6 animate-pulse">
                        <i class="fas fa-lock text-4xl"></i>
                    </div>
                    <h2 class="text-2xl font-bold text-slate-800 dark:text-white mb-3">Acceso Restringido</h2>
                    <p class="text-slate-500 dark:text-slate-400 max-w-md">
                        No tienes permisos asignados para visualizar ninguna sección en este momento.<br>
                        <span class="font-bold text-blue-600 dark:text-blue-400 mt-2 block italic">Por favor, comunícate con tu administrador para obtener acceso.</span>
                    </p>
                </div>

                <div id="view-empresas" class="view-section active">
                    <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
                        <div>
                            <h2 class="text-2xl font-bold dark:text-white">Directorio de Empresas</h2>
                            <p class="text-sm text-slate-500 dark:text-slate-300">Administra a tus clientes y activa sus entornos.</p>
                        </div>
                        <button id="btn-crear-empresa-view" onclick="window.abrirModalCrear()" class="rbac-hidden bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded-lg shadow-lg flex items-center gap-2">
                            <i class="fas fa-plus"></i> Añadir Nueva Empresa
                        </button>
                    </div>

                    <div class="bg-white dark:bg-darkcard rounded-xl shadow-sm border border-slate-100 dark:border-slate-700 overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse min-w-[1000px]">
                                <thead>
                                    <tr class="bg-slate-50 dark:bg-slate-800/80 text-slate-500 dark:text-slate-300 text-xs uppercase border-b border-slate-100 dark:border-slate-700">
                                        <th class="p-4 w-20">Código</th>
                                        <th class="p-4">Empresa & Contacto</th>
                                        <th class="p-4">RFC</th>
                                        <th class="p-4">Base de Datos</th>
                                        <th class="p-4 text-center">Activación</th>
                                        <th class="p-4 text-center">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody id="lista-empresas-tabla" class="divide-y divide-slate-100 dark:divide-slate-700 text-sm text-slate-700 dark:text-slate-200">
                                    </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div id="view-solicitudes" class="view-section">
                    <div class="mb-6">
                        <h2 class="text-2xl font-bold text-slate-800 dark:text-white">Bandeja de Solicitudes (Leads)</h2>
                        <p class="text-sm text-slate-500 dark:text-slate-300">Peticiones entrantes detectadas en tiempo real desde Firebase.</p>
                    </div>

                    <div class="bg-white dark:bg-darkcard rounded-xl shadow-sm border border-slate-100 dark:border-slate-700 overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse min-w-[1000px]">
                                <thead>
                                    <tr class="bg-slate-50 dark:bg-slate-800/80 text-slate-500 dark:text-slate-300 text-xs uppercase border-b border-slate-100 dark:border-slate-700">
                                        <th class="p-4">Fecha/Hora</th>
                                        <th class="p-4">Lead & Empresa</th>
                                        <th class="p-4">Interés & Requerimientos</th>
                                        <th class="p-4 text-center">Estado</th>
                                        <th class="p-4 text-center">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody id="tabla-leads-firebase" class="divide-y divide-slate-100 dark:divide-slate-700 text-sm text-slate-700 dark:text-slate-200">
                                    </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div id="view-licencias" class="view-section">
                    <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
                        <div>
                            <h2 class="text-2xl font-bold text-slate-800 dark:text-white">Gestión de Licencias</h2>
                            <p class="text-sm text-slate-500 dark:text-slate-300">Genera códigos de acceso y supervisa su asignación.</p>
                        </div>
                        <button id="btn-generar-licencia-view" onclick="window.generarLicenciaDialog()" class="rbac-hidden bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 px-4 rounded-lg shadow-lg flex items-center gap-2">
                            <i class="fas fa-key"></i> Generar Licencia
                        </button>
                    </div>

                    <div class="bg-white dark:bg-darkcard rounded-xl shadow-sm border border-slate-100 dark:border-slate-700 overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse min-w-[800px]">
                                <thead>
                                    <tr class="bg-slate-50 dark:bg-slate-800/80 text-slate-500 dark:text-slate-300 text-xs uppercase border-b border-slate-100 dark:border-slate-700">
                                        <th class="p-4">Código</th>
                                        <th class="p-4">Tipo</th>
                                        <th class="p-4 text-center">Duración</th>
                                        <th class="p-4 text-center">Estado</th>
                                        <th class="p-4 text-center">Empresa Asignada</th>
                                        <th class="p-4 text-center">Creada</th>
                                    </tr>
                                </thead>
                                <tbody id="lista-licencias-tabla" class="divide-y divide-slate-100 dark:divide-slate-700 text-sm text-slate-700 dark:text-slate-200">
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- USUARIOS Y ROLES (SUPERADMIN SOLO) -->
                <div id="view-usuarios" class="view-section">
                    <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
                        <div>
                            <h2 class="text-2xl font-bold text-slate-800 dark:text-white">Administradores del Sistema (RBAC)</h2>
                            <p class="text-sm text-slate-500 dark:text-slate-300">Gestiona accesos granulares a tus operadoras.</p>
                        </div>
                        <button onclick="window.abrirModalUsuario()" class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-2 px-4 rounded-lg shadow-lg flex items-center gap-2">
                            <i class="fas fa-user-plus"></i> Añadir Operador
                        </button>
                    </div>

                    <div class="bg-white dark:bg-darkcard rounded-xl shadow-sm border border-slate-100 dark:border-slate-700 overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse min-w-[800px]">
                                <thead>
                                    <tr class="bg-slate-50 dark:bg-slate-800/80 text-slate-500 dark:text-slate-300 text-xs uppercase border-b border-slate-100 dark:border-slate-700">
                                        <th class="p-4">Usuario</th>
                                        <th class="p-4 text-center">Rol Global</th>
                                        <th class="p-4">Permisos</th>
                                        <th class="p-4 text-center">Registro</th>
                                        <th class="p-4 text-center">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody id="lista-usuarios-tabla" class="divide-y divide-slate-100 dark:divide-slate-700 text-sm text-slate-700 dark:text-slate-200">
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- VISOR DE AUDITORIAS (SUPERADMIN SOLO) -->
                <div id="view-auditoria" class="view-section">
                    <div class="mb-6">
                        <h2 class="text-2xl font-bold text-slate-800 dark:text-white">Bitácora Forense de Movimientos</h2>
                        <p class="text-sm text-slate-500 dark:text-slate-300">Monitoreo absoluto de IP, acciones y autores (Max 200 Logs).</p>
                    </div>

                    <div class="bg-white dark:bg-darkcard rounded-xl shadow-sm border border-slate-100 dark:border-slate-700 overflow-hidden">
                        <div class="overflow-x-auto h-[600px] overflow-y-scroll custom-scrollbar">
                            <table class="w-full text-left border-collapse min-w-[800px]">
                                <thead class="sticky top-0 z-10">
                                    <tr class="bg-slate-50 dark:bg-slate-800/90 backdrop-blur-sm text-slate-500 dark:text-slate-300 text-xs uppercase border-b border-slate-100 dark:border-slate-700">
                                        <th class="p-4 w-40">Fecha (Stamp)</th>
                                        <th class="p-4 text-center">IP Conectada</th>
                                        <th class="p-4 font-bold">Autor</th>
                                        <th class="p-4 text-center text-blue-600 dark:text-blue-400">Acción Realizada</th>
                                        <th class="p-4">Detalles Exactos</th>
                                    </tr>
                                </thead>
                                <tbody id="lista-auditoria-tabla" class="divide-y divide-slate-100 dark:divide-slate-700 text-xs font-mono text-slate-700 dark:text-slate-300">
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- VISOR DE CONEXIONES -->
                <div id="view-conexiones" class="view-section">
                    <div class="mb-6">
                        <h2 class="text-2xl font-bold text-slate-800 dark:text-white">Registro de Conexiones Exitosas</h2>
                        <p class="text-sm text-slate-500 dark:text-slate-300">Monitorea quién entra al sistema y desde dónde geográficamente.</p>
                    </div>

                    <div class="bg-white dark:bg-darkcard rounded-xl shadow-sm border border-slate-100 dark:border-slate-700 overflow-hidden">
                        <div class="overflow-x-auto h-[600px] overflow-y-scroll custom-scrollbar">
                            <table class="w-full text-left border-collapse min-w-[800px]">
                                <thead class="sticky top-0 z-10">
                                    <tr class="bg-slate-50 dark:bg-slate-800/90 backdrop-blur-sm text-slate-500 dark:text-slate-300 text-xs uppercase border-b border-slate-100 dark:border-slate-700">
                                        <th class="p-4 w-40">Fecha de Conexión</th>
                                        <th class="p-4">Usuario</th>
                                        <th class="p-4 text-center">IP</th>
                                        <th class="p-4 text-center">Coordenadas</th>
                                        <th class="p-4">Región/País</th>
                                    </tr>
                                </thead>
                                <tbody id="lista-conexiones-tabla" class="divide-y divide-slate-100 dark:divide-slate-700 text-xs font-mono text-slate-700 dark:text-slate-300">
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- VISOR DE INTENTOS DE ACCESO -->
                <div id="view-accesos" class="view-section">
                    <div class="mb-6">
                        <h2 class="text-2xl font-bold text-slate-800 dark:text-white">Intentos de Acceso Físico</h2>
                        <p class="text-sm text-slate-500 dark:text-slate-300">Historial forense de logins y bloqueos por credenciales incorrectas.</p>
                    </div>

                    <div class="bg-white dark:bg-darkcard rounded-xl shadow-sm border border-slate-100 dark:border-slate-700 overflow-hidden">
                        <div class="overflow-x-auto h-[600px] overflow-y-scroll custom-scrollbar">
                            <table class="w-full text-left border-collapse min-w-[800px]">
                                <thead class="sticky top-0 z-10">
                                    <tr class="bg-slate-50 dark:bg-slate-800/90 backdrop-blur-sm text-slate-500 dark:text-slate-300 text-xs uppercase border-b border-slate-100 dark:border-slate-700">
                                        <th class="p-4 w-40">Marca de Tiempo</th>
                                        <th class="p-4">Intento Usuario</th>
                                        <th class="p-4 text-center">IP Origen</th>
                                        <th class="p-4 text-center">Resultado</th>
                                        <th class="p-4">Analítica/Motivo</th>
                                    </tr>
                                </thead>
                                <tbody id="lista-accesos-tabla" class="divide-y divide-slate-100 dark:divide-slate-700 text-xs font-mono text-slate-700 dark:text-slate-300">
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <!-- IFIX GENERIC VIEW -->
                <div id="view-ifix_generic" class="view-section">
                    <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
                        <div>
                            <h2 id="ifix_title" class="text-2xl font-bold dark:text-white">...</h2>
                            <p id="ifix_subtitle" class="text-sm text-slate-500 dark:text-slate-300">...</p>
                        </div>
                        <button id="btn-crear-ifix" onclick="window.abrirModalIfix()" class="bg-orange-500 hover:bg-orange-600 text-white font-bold py-2 px-4 rounded-lg shadow-lg flex items-center gap-2">
                            <i class="fas fa-plus"></i> <span id="btn-crear-ifix-text">Añadir Nuevo</span>
                        </button>
                    </div>

                    <div class="bg-white dark:bg-darkcard rounded-xl shadow-sm border border-slate-100 dark:border-slate-700 overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse min-w-[800px]">
                                <thead>
                                    <tr id="ifix_table_head" class="bg-slate-50 dark:bg-slate-800/80 text-slate-500 dark:text-slate-300 text-xs uppercase border-b border-slate-100 dark:border-slate-700">
                                        <!-- Generado dinamicamente -->
                                    </tr>
                                </thead>
                                <tbody id="ifix_table_body" class="divide-y divide-slate-100 dark:divide-slate-700 text-sm text-slate-700 dark:text-slate-200">
                                    <!-- Generado dinamicamente -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </main>
        </div>
    </div>

    <div id="modal-empresa" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm" onclick="window.cerrarModal()"></div>
        
        <div class="bg-white dark:bg-darkcard rounded-2xl shadow-2xl border border-slate-100 dark:border-slate-700 w-full max-w-3xl z-10 overflow-hidden transform transition-all">
            <div class="flex justify-between items-center p-5 border-b border-slate-100 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50">
                <h3 id="modal-titulo" class="text-lg font-bold flex items-center gap-2">
                    <div class="w-8 h-8 rounded-lg bg-blue-600 flex justify-center items-center text-white"><i class="fas fa-building"></i></div>
                    <span>Registrar Nueva Empresa</span>
                </h3>
                <button onclick="window.cerrarModal()" class="text-slate-400 hover:text-red-500 transition"><i class="fas fa-times text-xl"></i></button>
            </div>
            
            <form id="form-empresa" class="p-6">
                <input type="hidden" name="action" id="form-action" value="crear_empresa">
                <input type="hidden" name="id_empresa" id="form-id" value="">
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label class="block mb-1 text-xs font-bold text-slate-700 dark:text-slate-300">Razón Social *</label>
                        <input type="text" name="nombre_empresa" id="form-nombre" required autocomplete="off" class="bg-slate-50 border border-slate-200 text-slate-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 w-full p-2.5 dark:bg-slate-900 dark:border-slate-600 dark:text-white outline-none mb-4">
                        
                        <label class="block mb-1 text-xs font-bold text-slate-700 dark:text-slate-300">Código Único *</label>
                        <input type="text" name="codigo_empresa" id="form-codigo" required autocomplete="off" class="bg-slate-50 border border-slate-200 text-slate-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 w-full p-2.5 dark:bg-slate-900 dark:border-slate-600 dark:text-white outline-none mb-4 uppercase">
                        
                        <label class="block mb-1 text-xs font-bold text-slate-700 dark:text-slate-300">RFC</label>
                        <input type="text" name="rfc" id="form-rfc" autocomplete="off" class="bg-slate-50 border border-slate-200 text-slate-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 w-full p-2.5 dark:bg-slate-900 dark:border-slate-600 dark:text-white outline-none uppercase">
                    </div>
                    <div>
                        <label class="block mb-1 text-xs font-bold text-slate-700 dark:text-slate-300">Correo de Contacto</label>
                        <input type="email" name="correo" id="form-correo" autocomplete="off" class="bg-slate-50 border border-slate-200 text-slate-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 w-full p-2.5 dark:bg-slate-900 dark:border-slate-600 dark:text-white outline-none mb-4">

                        <label class="block mb-1 text-xs font-bold text-slate-700 dark:text-slate-300">Teléfono</label>
                        <input type="text" name="telefono" id="form-telefono" autocomplete="off" class="bg-slate-50 border border-slate-200 text-slate-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 w-full p-2.5 dark:bg-slate-900 dark:border-slate-600 dark:text-white outline-none mb-4">
                        
                        <label class="block mb-1 text-xs font-bold text-slate-700 dark:text-slate-300">Asignar Licencia (Opcional)</label>
                        <select name="licencia_codigo" id="form-licencia" class="bg-indigo-50 border border-indigo-200 text-indigo-900 text-sm rounded-lg focus:ring-indigo-500 focus:border-indigo-500 w-full p-2.5 dark:bg-indigo-900/30 dark:border-indigo-500/50 dark:text-indigo-200 outline-none mb-4 uppercase font-mono cursor-pointer">
                            <option value="">Ninguna / Mantener Actual</option>
                        </select>
                    </div>
                    
                    <div class="md:col-span-2">
                        <label class="block mb-1 text-xs font-bold text-slate-700 dark:text-slate-300">Dirección Completa</label>
                        <textarea name="direccion" id="form-direccion" rows="2" class="bg-slate-50 border border-slate-200 text-slate-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 w-full p-2.5 dark:bg-slate-900 dark:border-slate-600 dark:text-white outline-none resize-none"></textarea>
                    </div>
                </div>

                <div class="mt-6 flex justify-end gap-3 pt-5 border-t border-slate-100 dark:border-slate-700">
                    <button type="button" onclick="window.cerrarModal()" class="px-5 py-2.5 text-sm font-bold text-slate-600 bg-slate-200 hover:bg-slate-300 rounded-lg transition dark:bg-slate-700 dark:text-slate-300">Cancelar</button>
                    <button type="submit" id="btn-submit" class="px-5 py-2.5 text-sm font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg transition shadow-lg shadow-blue-500/30 flex items-center gap-2">
                        <i class="fas fa-save"></i> <span id="btn-texto">Guardar</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL USUARIOS -->
    <div id="modal-usuario" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm" onclick="window.cerrarModalUsuario()"></div>
        
        <div class="bg-white dark:bg-darkcard rounded-2xl shadow-2xl border border-slate-100 dark:border-slate-700 w-full max-w-lg z-10 overflow-hidden transform transition-all">
            <div class="flex justify-between items-center p-5 border-b border-slate-100 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50">
                <h3 id="modal-usu-titulo" class="text-lg font-bold flex items-center gap-2">
                    <div class="w-8 h-8 rounded-lg bg-emerald-600 flex justify-center items-center text-white"><i class="fas fa-user-shield"></i></div>
                    <span>Registrar Operador</span>
                </h3>
                <button onclick="window.cerrarModalUsuario()" class="text-slate-400 hover:text-red-500 transition"><i class="fas fa-times text-xl"></i></button>
            </div>
            
            <form id="form-usuario" class="p-6 h-[400px] overflow-y-auto custom-scrollbar">
                <input type="hidden" name="action" id="form-usu-action" value="crear_usuario">
                <input type="hidden" name="id_usuario" id="form-usu-id" value="">
                
                <label class="block mb-1 text-xs font-bold text-slate-700 dark:text-slate-300">Usuario (Login) *</label>
                <input type="text" name="username" id="form-usu-name" required autocomplete="off" class="bg-slate-50 border border-slate-200 text-slate-900 text-sm rounded-lg focus:ring-emerald-500 focus:border-emerald-500 w-full p-2.5 dark:bg-slate-900 dark:border-slate-600 dark:text-white outline-none mb-4">
                
                <label class="block mb-1 text-xs font-bold text-slate-700 dark:text-slate-300">Contraseña (Dejar en blanco para no cambiar)</label>
                <input type="password" name="password" id="form-usu-pass" autocomplete="new-password" class="bg-slate-50 border border-slate-200 text-slate-900 text-sm rounded-lg focus:ring-emerald-500 focus:border-emerald-500 w-full p-2.5 dark:bg-slate-900 dark:border-slate-600 dark:text-white outline-none mb-4">
                
                <label class="block mb-1 text-xs font-bold text-slate-700 dark:text-slate-300">Rol *</label>
                <select name="rol" id="form-usu-rol" onchange="document.getElementById('permisos-container').style.display = this.value === 'superadmin' ? 'none' : 'block';" class="bg-slate-50 border border-slate-200 text-slate-900 text-sm rounded-lg focus:ring-emerald-500 focus:border-emerald-500 w-full p-2.5 dark:bg-slate-900 dark:border-slate-600 dark:text-white outline-none mb-4 uppercase">
                    <option value="superadmin">Dueño / Superadmin (Acceso Total)</option>
                    <option value="subadmin_saas">Administrador SaaS (Gestión Global)</option>
                    <option value="operador_helpdesk" selected>Operador HelpDesk</option>
                    <option value="operador_ifix">Operador iFix (Laboratorio)</option>
                </select>

                <div id="permisos-container">
                    <!-- SECCIÓN HELPDESK -->
                    <h4 class="text-xs font-bold text-blue-600 dark:text-blue-400 mb-2 mt-4 border-b dark:border-slate-700 pb-1 flex items-center gap-2">
                        <i class="fas fa-headset"></i> MÓDULO HELPDESK (EMPRESAS / LICENCIAS)
                    </h4>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-sm text-slate-700 dark:text-slate-300 mb-4">
                        <label class="flex items-center gap-2 font-bold"><input type="checkbox" name="permisos[]" value="ver_empresas" class="accent-blue-600"> Ver Empresas</label>
                        <label class="flex items-center gap-2 font-bold"><input type="checkbox" name="permisos[]" value="ver_licencias" class="accent-blue-600"> Ver Licencias</label>
                        <label class="flex items-center gap-2 font-bold"><input type="checkbox" name="permisos[]" value="ver_solicitudes" class="accent-blue-600"> Ver Solicitudes</label>
                        <label class="flex items-center gap-2"><input type="checkbox" name="permisos[]" value="leads_atender" class="accent-blue-600"> Atender Prospectos</label>
                        <label class="flex items-center gap-2"><input type="checkbox" name="permisos[]" value="empresas_crear" class="accent-blue-600"> Alta de Empresa</label>
                        <label class="flex items-center gap-2"><input type="checkbox" name="permisos[]" value="empresas_editar" class="accent-blue-600"> Editar Datos</label>
                        <label class="flex items-center gap-2"><input type="checkbox" name="permisos[]" value="empresas_activar" class="accent-blue-600"> Suspensión / Activación</label>
                        <label class="flex items-center gap-2"><input type="checkbox" name="permisos[]" value="licencias_gestionar" class="accent-blue-600"> Generar Licencias</label>
                        <label class="flex items-center gap-2 text-orange-500"><input type="checkbox" name="permisos[]" value="db_backup" class="accent-orange-500"> Respaldo SQL</label>
                        <label class="flex items-center gap-2 text-orange-600"><input type="checkbox" name="permisos[]" value="db_regenerar" class="accent-orange-600"> Regenerar BD</label>
                        <label class="flex items-center gap-2 text-red-500"><input type="checkbox" name="permisos[]" value="db_eliminar" class="accent-red-600"> Eliminar Empresa</label>
                    </div>

                    <!-- SECCIÓN IFIX -->
                    <h4 class="text-xs font-bold text-orange-600 dark:text-orange-400 mb-2 mt-4 border-b dark:border-slate-700 pb-1 flex items-center gap-2">
                        <i class="fas fa-wrench"></i> MÓDULO IFIX (LABORATORIO)
                    </h4>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-sm text-slate-700 dark:text-slate-300 mb-4">
                        <label class="flex items-center gap-2 font-bold"><input type="checkbox" name="permisos[]" value="ifix_ver_dev" class="accent-orange-600"> Ver Catálogo Dev</label>
                        <label class="flex items-center gap-2 font-bold"><input type="checkbox" name="permisos[]" value="ifix_ver_maint" class="accent-orange-600"> Ver Catálogo Mantenimiento</label>
                        <label class="flex items-center gap-2 font-bold"><input type="checkbox" name="permisos[]" value="ifix_ver_rep" class="accent-orange-600"> Ver Inventario Reparaciones</label>
                        <label class="flex items-center gap-2 font-bold"><input type="checkbox" name="permisos[]" value="ifix_ver_leads" class="accent-orange-600"> Ver Bandejas Leads</label>
                        <label class="flex items-center gap-2"><input type="checkbox" name="permisos[]" value="ifix_crear" class="accent-orange-600"> Añadir Registros</label>
                        <label class="flex items-center gap-2"><input type="checkbox" name="permisos[]" value="ifix_editar" class="accent-orange-600"> Editar Registros</label>
                        <label class="flex items-center gap-2 text-red-500"><input type="checkbox" name="permisos[]" value="ifix_eliminar" class="accent-red-600"> Eliminar Registros</label>
                    </div>

                    <!-- SECCIÓN SAAS -->
                    <h4 class="text-xs font-bold text-indigo-600 dark:text-indigo-400 mb-2 mt-4 border-b dark:border-slate-700 pb-1 flex items-center gap-2">
                        <i class="fas fa-cloud"></i> SEGURIDAD Y SaaS (LOGS)
                    </h4>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-sm text-slate-700 dark:text-slate-300">
                        <label class="flex items-center gap-2"><input type="checkbox" name="permisos[]" value="ver_log_auditoria" class="accent-indigo-600"> Ver Auditoría (FBI)</label>
                        <label class="flex items-center gap-2"><input type="checkbox" name="permisos[]" value="ver_log_conexiones" class="accent-indigo-600"> Ver Conexiones</label>
                        <label class="flex items-center gap-2"><input type="checkbox" name="permisos[]" value="ver_log_accesos" class="accent-indigo-600"> Ver Log de Logins</label>
                        <label class="flex items-center gap-2 text-indigo-700 font-bold"><input type="checkbox" name="permisos[]" value="admin_usuarios_gestionar" class="accent-indigo-700"> Gestionar Operadores</label>
                    </div>
                </div>

                <div class="mt-6 flex justify-end gap-3 pt-5 border-t border-slate-100 dark:border-slate-700">
                    <button type="button" onclick="window.cerrarModalUsuario()" class="px-5 py-2.5 text-sm font-bold text-slate-600 bg-slate-200 hover:bg-slate-300 rounded-lg transition dark:bg-slate-700 dark:text-slate-300">Cancelar</button>
                    <button type="submit" class="px-5 py-2.5 text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg transition shadow-lg shadow-emerald-500/30 flex items-center gap-2">
                        <i class="fas fa-save"></i> <span>Guardar</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
    <!-- MODAL GENÉRICO IFIX -->
    <div id="modal-ifix" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm" onclick="window.cerrarModalIfix()"></div>
        
        <div class="bg-white dark:bg-darkcard rounded-2xl shadow-2xl border border-slate-100 dark:border-slate-700 w-full max-w-lg z-10 overflow-hidden transform transition-all">
            <div class="flex justify-between items-center p-5 border-b border-slate-100 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50">
                <h3 class="text-lg font-bold flex items-center gap-2">
                    <div class="w-8 h-8 rounded-lg bg-orange-500 flex justify-center items-center text-white"><i class="fas fa-edit"></i></div>
                    <span id="modal-ifix-titulo">Administrar Registro</span>
                </h3>
                <button onclick="window.cerrarModalIfix()" class="text-slate-400 hover:text-red-500 transition"><i class="fas fa-times text-xl"></i></button>
            </div>
            
            <form id="form-ifix" class="p-6 h-[400px] overflow-y-auto custom-scrollbar">
                <input type="hidden" name="id" id="form-ifix-id" value="">
                
                <div id="ifix-form-content" class="flex flex-col gap-4">
                    <!-- Elementos dinámicos del formulario -->
                </div>

                <div class="mt-6 flex justify-end gap-3 pt-5 border-t border-slate-100 dark:border-slate-700">
                    <button type="button" onclick="window.cerrarModalIfix()" class="px-5 py-2.5 text-sm font-bold text-slate-600 bg-slate-200 hover:bg-slate-300 rounded-lg transition dark:bg-slate-700 dark:text-slate-300">Cancelar</button>
                    <button type="submit" class="px-5 py-2.5 text-sm font-bold text-white bg-orange-500 hover:bg-orange-600 rounded-lg transition shadow-lg flex items-center gap-2">
                        <i class="fas fa-save"></i> <span>Guardar</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script type="module" src="../assets/js/app.js?v=<?php echo time(); ?>"></script>
    <script type="module" src="../assets/js/ifix.js?v=<?php echo time(); ?>"></script>
</body>
</html>