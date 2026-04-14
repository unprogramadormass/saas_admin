// app.js - Gestión de Empresas y Solicitudes
import { initializeApp } from "https://www.gstatic.com/firebasejs/12.10.0/firebase-app.js";
import { getFirestore, collection, onSnapshot, query, orderBy, doc, updateDoc, setDoc, serverTimestamp } from "https://www.gstatic.com/firebasejs/12.10.0/firebase-firestore.js";

// Configuración de Firebase
const firebaseConfig = {
    apiKey: "AIzaSyBlXqQ10nDYp2oHqvlzD_vl3VyZT505gYA",
    authDomain: "ticketcore-eb7f7.firebaseapp.com",
    projectId: "ticketcore-eb7f7",
    storageBucket: "ticketcore-eb7f7.firebasestorage.app",
    messagingSenderId: "739287795665",
    appId: "1:739287795665:web:b9ac7a9310af87e07b02f0",
    measurementId: "G-4ZM1Y4YFBT"
};

const app = initializeApp(firebaseConfig);
const db = getFirestore(app);

// --- INICIALIZACIÓN Y CACHÉ ---
document.addEventListener('DOMContentLoaded', () => {
    // RBAC INIT
    window.hasPerm = (perm) => {
        if (window.userRole === 'superadmin') return true;
        return window.userPerms && window.userPerms.includes(perm);
    };

    window.applyRBAC = () => {
        const permMap = {
            'ver_empresas': ['nav-empresas'],
            'ver_licencias': ['nav-licencias', 'btn-generar-licencia-view'],
            'ver_solicitudes': ['nav-solicitudes'],
            'empresas_crear': ['btn-crear-empresa-view'],
            'admin_usuarios_gestionar': ['nav-usuarios'],
            'ver_log_auditoria': ['nav-auditoria'],
            'ver_log_conexiones': ['nav-conexiones'],
            'ver_log_accesos': ['nav-accesos'],
            'ifix_ver_dev': ['nav-ifix_grp_dev'],
            'ifix_ver_maint': ['nav-ifix_grp_maint'],
            'ifix_ver_rep': ['nav-ifix_grp_rep'],
            'ifix_ver_leads': ['nav-ifix_leads_cotizaciones', 'nav-ifix_leads_reciclaje']
        };

        // Reset: Volver a ocultar todo lo que controlamos por RBAC antes de evaluar
        Object.values(permMap).flat().forEach(id => {
            document.getElementById(id)?.classList.add('rbac-hidden');
        });
        document.querySelectorAll('[id^="nav-master-"]').forEach(el => el.classList.add('rbac-hidden'));

        // Unhide based on map
        for (const [perm, ids] of Object.entries(permMap)) {
            if (window.hasPerm(perm)) {
                ids.forEach(id => document.getElementById(id)?.classList.remove('rbac-hidden'));
            }
        }

        // Master Group Visibility
        if (window.hasPerm('ver_empresas') || window.hasPerm('ver_licencias') || window.hasPerm('ver_solicitudes')) {
            document.getElementById('nav-master-helpdesk')?.classList.remove('rbac-hidden');
        }
        if (window.hasPerm('admin_usuarios_gestionar') || window.hasPerm('ver_log_auditoria') || window.hasPerm('ver_log_conexiones') || window.hasPerm('ver_log_accesos')) {
            document.getElementById('nav-master-saas')?.classList.remove('rbac-hidden');
        }
        if (window.hasPerm('ifix_ver_dev') || window.hasPerm('ifix_ver_maint') || window.hasPerm('ifix_ver_rep') || window.hasPerm('ifix_ver_leads')) {
            document.getElementById('nav-master-ifix')?.classList.remove('rbac-hidden');
        }

        // --- Lógica de Pantalla "Sin Acceso" ---
        const visibleGroups = document.querySelectorAll('[id^="nav-master-"]:not(.rbac-hidden)');
        const noAccessView = document.getElementById('view-no-access');
        
        if (visibleGroups.length === 0 && window.userRole !== 'superadmin') {
            // Ocultar todas las secciones y mostrar mensaje de error
            document.querySelectorAll('.view-section').forEach(v => v.classList.remove('active'));
            noAccessView?.classList.add('active');
            noAccessView?.classList.remove('hidden');
            document.getElementById('header-title').innerText = "Acceso Restringido";
        } else {
            // Si hay permisos, asegurar que la pantalla de error esté oculta
            noAccessView?.classList.remove('active');
            noAccessView?.classList.add('hidden');
            
            // Si estábamos en pantalla de error y ahora hay permisos, saltar a la primera vista válida
            if (document.getElementById('header-title').innerText === "Acceso Restringido") {
                 const firstView = visibleGroups[0].id.replace('nav-master-', '');
                 // Mapeo simple de grupo a vista por defecto
                 const defaultView = { 'helpdesk': 'empresas', 'saas': 'usuarios', 'ifix': 'ifix_dev' }[firstView] || 'empresas';
                 window.cambiarVista(defaultView);
            }
        }
    };

    window.applyRBAC();

    // Listener de Sincronización Instantánea RBAC
    if (window.userId && window.userId !== '0') {
        onSnapshot(doc(db, "perms_sync", window.userId), (snap) => {
            // Ignorar el trigger inicial nulo si no existe
            if (!snap.exists()) return;

            // Pequeño delay para asegurar que el commit de DB terminó antes de la consulta
            setTimeout(() => {
                const fd = new FormData(); 
                fd.append('action', 'sync_session'); 
                fd.append('csrf_token', window.csrfToken);

                fetch('../backend/api/backend.php', { method: 'POST', body: fd })
                    .then(r => {
                        if (!r.ok) throw new Error("HTTP " + r.status);
                        return r.json();
                    })
                    .then(res => {
                        if (res.success) {
                            window.userRole = res.rol;
                            window.userPerms = res.permisos;
                            window.applyRBAC();
                            
                            // Recargar datos si es necesario
                            if (window.hasPerm('admin_usuarios_gestionar') && typeof window.cargarUsuarios === 'function') window.cargarUsuarios();

                            // Feedback visual discreto
                            const Toast = Swal.mixin({
                                toast: true,
                                position: 'top-end',
                                showConfirmButton: false,
                                timer: 3000,
                                timerProgressBar: true
                            });
                            Toast.fire({
                                icon: 'success',
                                title: '¡Permisos sincronizados!',
                                text: 'La interfaz se ha actualizado en tiempo real.'
                            });
                        } else {
                            console.error("Error en sincronización RBAC:", res.error);
                            // Si es un error de sesión/autorización, mostrar alerta fuerte
                            if (res.error === 'No autorizado' || res.error.includes('CSRF')) {
                                Swal.fire('Error de Sesión', 'Tu sesión ha expirado o hay un problema de seguridad. Por favor, recarga la página.', 'warning');
                            }
                        }
                    })
                    .catch(e => {
                        console.error("Fallo crítico en sincronización:", e);
                    });
            }, 800);
        });
    }

    // Auto-load data if permitted (SaaS & Logs)
    if (window.hasPerm('admin_usuarios_gestionar') && typeof window.cargarUsuarios === 'function') window.cargarUsuarios();
    if (window.hasPerm('ver_log_auditoria') && typeof window.cargarAuditoria === 'function') window.cargarAuditoria();
    if (window.hasPerm('ver_log_conexiones') && typeof window.cargarConexiones === 'function') window.cargarConexiones();
    if (window.hasPerm('ver_log_accesos') && typeof window.cargarAccesos === 'function') window.cargarAccesos();


    // Restaurar Tema desde Caché
    if (localStorage.getItem('theme') === 'dark') {
        document.body.classList.add('dark');
        actualizarIconoTema(true);
    }

    // Restaurar Vista desde Caché
    const ultimaVista = localStorage.getItem('activeView') || 'empresas';
    window.cambiarVista(ultimaVista);

    // Cargar datos
    escucharLeads();
    cargarTabla();
    cargarLicencias();

    // Listener del Formulario
    const form = document.getElementById('form-empresa');
    if(form) form.addEventListener('submit', manejarEnvioFormulario);
});

// --- FUNCIONES GLOBALES (Window) ---

window.toggleSidebar = () => {
    const sidebar = document.getElementById('sidebar');
    // Maneja el toggle para móvil y escritorio
    sidebar.classList.toggle('-translate-x-full'); 
    sidebar.classList.toggle('hidden');
};

window.toggleNav = (groupId) => {
    const group = document.getElementById('group-' + groupId);
    const icon = document.getElementById('icon-' + groupId);
    if (!group || !icon) return;
    
    if (group.classList.contains('hidden')) {
        group.classList.remove('hidden');
        icon.classList.remove('rotate-180');
    } else {
        group.classList.add('hidden');
        icon.classList.add('rotate-180');
    }
};

window.cambiarVista = (vista) => {
    // Guardar en caché la sección actual
    localStorage.setItem('activeView', vista);

    document.querySelectorAll('.view-section').forEach(s => s.classList.remove('active'));
    const target = document.getElementById(`view-${vista}`);
    if(target) target.classList.add('active');
    
    // Actualizar Header
    const header = document.getElementById('header-title');
    if(header) {
        if(vista === 'empresas') header.innerText = 'Gestión de Empresas';
        else if(vista === 'solicitudes') header.innerText = 'Bandeja de Solicitudes';
        else if(vista === 'licencias') header.innerText = 'Gestión de Licencias';
        else if(vista === 'usuarios') header.innerText = 'Administradores';
        else if(vista === 'auditoria') header.innerText = 'Registro de Auditoría';
        else if(vista === 'conexiones') header.innerText = 'Conexiones Activas';
        else if(vista === 'accesos') header.innerText = 'Intentos de Acceso';
    }

    // Estilos de navegación
    document.querySelectorAll('.nav-btn').forEach(btn => {
        btn.classList.remove('bg-blue-50', 'dark:bg-slate-800/80', 'border-blue-600', 'text-blue-700', 'dark:text-blue-400', 'bg-orange-50', 'border-orange-500', 'text-orange-600', 'dark:text-orange-400');
        btn.classList.add('border-transparent', 'text-slate-700', 'dark:text-slate-200');
    });
    const btnActivo = document.getElementById(`nav-${vista}`);
    if(btnActivo) {
        btnActivo.classList.remove('border-transparent', 'text-slate-700', 'dark:text-slate-200');
        btnActivo.classList.add('bg-blue-50', 'dark:bg-slate-800/80', 'border-blue-600', 'text-blue-700', 'dark:text-blue-400');
    }
};

window.abrirModalCrear = () => {
    const form = document.getElementById('form-empresa');
    if(form) form.reset();
    document.getElementById('form-action').value = 'crear_empresa';
    document.getElementById('form-id').value = '';
    document.getElementById('form-codigo').readOnly = false;
    document.getElementById('form-licencia').value = ''; // Reset select
    document.getElementById('modal-titulo').querySelector('span').innerText = 'Registrar Nueva Empresa';
    document.getElementById('modal-empresa').classList.remove('hidden');
};

window.abrirModalEditar = (emp) => {
    const form = document.getElementById('form-empresa');
    if(form) {
        form.reset();
        document.getElementById('form-action').value = 'editar_empresa';
        document.getElementById('form-id').value = emp.id;
        document.getElementById('form-nombre').value = emp.nombre_empresa;
        document.getElementById('form-codigo').value = emp.codigo_empresa;
        document.getElementById('form-codigo').readOnly = true;
        document.getElementById('form-rfc').value = emp.rfc || '';
        document.getElementById('form-correo').value = emp.correo_contacto || '';
        document.getElementById('form-telefono').value = emp.telefono || '';
        document.getElementById('form-direccion').value = emp.direccion || '';
        document.getElementById('form-licencia').value = ''; // Option: "Mantener Actual"
        document.getElementById('modal-titulo').querySelector('span').innerText = 'Editar Empresa';
        document.getElementById('modal-empresa').classList.remove('hidden');
    }
};

window.cerrarModal = () => document.getElementById('modal-empresa').classList.add('hidden');

// --- UTILIDAD DE BLINDAJE XSS ---
function escapeHTML(str) {
    if (!str) return '';
    return str.toString()
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

// --- GESTIÓN DE DATOS (MySQL) ---

function cargarTabla() {
    const fd = new FormData();
    fd.append('action', 'listar');
    fd.append('csrf_token', window.csrfToken);
    fetch('../backend/api/backend.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            const tbody = document.getElementById('lista-empresas-tabla');
            if(!tbody) return;
            tbody.innerHTML = data.map(emp => {
                let badgeVencimiento = '';
                if (emp.fecha_vencimiento === '2099-12-31') {
                    badgeVencimiento = `<span class="px-2 py-1 text-[10px] font-bold text-white bg-blue-500 rounded-full">Permanente</span>`;
                } else if (emp.fecha_vencimiento) {
                    const hoy = new Date();
                    const exp = new Date(emp.fecha_vencimiento);
                    const diffDays = Math.ceil((exp - hoy) / (1000 * 60 * 60 * 24));
                    if (diffDays <= 0) {
                        badgeVencimiento = `<span class="px-2 py-1 text-[10px] font-bold text-white bg-red-500 rounded-full">Expirada</span>`;
                    } else {
                        badgeVencimiento = `<span class="px-2 py-1 text-[10px] font-bold text-white bg-emerald-500 rounded-full">Vigente (${diffDays}d)</span>`;
                    }
                }

                return `
                <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50 transition border-b dark:border-slate-700">
                    <td class="p-4 font-bold text-blue-600 dark:text-blue-400">${escapeHTML(emp.codigo_empresa)}</td>
                    <td class="p-4">
                        <div class="font-bold">${escapeHTML(emp.nombre_empresa)}</div>
                        <div class="text-xs text-slate-500"><i class="fas fa-envelope mr-1"></i> ${escapeHTML(emp.correo_contacto || 'N/A')}</div>
                    </td>
                    <td class="p-4 font-mono text-xs">${escapeHTML(emp.rfc || 'N/A')}</td>
                    <td class="p-4">
                        <div class="mb-1"><code class="bg-slate-100 dark:bg-slate-800 px-2 py-1 rounded text-xs">${escapeHTML(emp.db_name)}</code></div>
                        <div>${badgeVencimiento}</div>
                    </td>
                    <td class="p-4 text-center">
                        <label class="relative inline-flex items-center ${window.hasPerm('empresas_activar') ? 'cursor-pointer' : 'opacity-50 cursor-not-allowed'}">
                            <input type="checkbox" class="sr-only peer" ${emp.activation == 1 ? 'checked' : ''} 
                                ${window.hasPerm('empresas_activar') ? `onchange="window.cambiarEstado(${emp.id}, this.checked ? 1 : 0)"` : 'disabled'}>
                            <div class="w-11 h-6 bg-red-500 rounded-full peer peer-checked:bg-green-500 after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:after:translate-x-full shadow-inner"></div>
                        </label>
                    </td>
                    <td class="p-4 text-center">
                        <div class="flex items-center justify-center gap-2">
                            ${window.hasPerm('empresas_editar') ? `
                            <button onclick='window.abrirModalEditar(${JSON.stringify(emp).replace(/'/g, "\\'")})' title="Editar" 
                                class="bg-slate-100 text-slate-600 hover:bg-blue-600 hover:text-white p-2 rounded-lg transition dark:bg-slate-800 dark:text-slate-400">
                                <i class="fas fa-edit"></i>
                            </button>` : ''}
                            
                            ${(window.hasPerm('db_regenerar') || window.hasPerm('db_backup') || window.hasPerm('db_eliminar')) ? `
                            <button onclick="window.opcionesMantenimiento('${emp.id}', '${escapeHTML(emp.nombre_empresa)}')" title="Mantenimiento de BD" 
                                class="bg-indigo-100 text-indigo-700 hover:bg-indigo-600 hover:text-white p-2 rounded-lg transition dark:bg-indigo-900/50 dark:text-indigo-400">
                                <i class="fas fa-database"></i>
                            </button>` : ''}
                        </div>
                    </td>
                </tr>`;
            }).join('');
        });
}

function manejarEnvioFormulario(e) {
    e.preventDefault();
    const fd = new FormData(e.target);
    fd.append('csrf_token', window.csrfToken);
    
    fetch('../backend/api/backend.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(data => {
        if(data.success) {
            Swal.fire('¡Éxito!', 'Operación completada.', 'success');
            window.cerrarModal();
            cargarTabla();
            cargarLicencias();
        } else {
            Swal.fire('Error', data.error, 'error');
        }
    });
}

window.opcionesMantenimiento = (id, nombre) => {
    let html = `<div class="flex flex-col gap-3 mt-4">`;
    if (window.hasPerm('db_backup')) {
        html += `<a href="../backend/api/backup.php?id=${id}" class="w-full text-left bg-emerald-50 text-emerald-700 p-3 rounded-lg font-bold hover:bg-emerald-100 border border-emerald-200 shadow-sm transition"><i class="fas fa-download w-6 text-center"></i> Descargar Respaldo .SQL</a>`;
    }
    if (window.hasPerm('db_regenerar')) {
        html += `<button onclick="Swal.close(); window.confirmarRegeneracion('${id}', '${escapeHTML(nombre)}')" class="w-full text-left bg-orange-50 text-orange-700 p-3 rounded-lg font-bold hover:bg-orange-100 border border-orange-200 shadow-sm transition"><i class="fas fa-sync-alt w-6 text-center"></i> Formatear y Regenerar BD</button>`;
    }
    if (window.hasPerm('db_eliminar')) {
        html += `<button onclick="Swal.close(); window.confirmarEliminacionDB('${id}', '${escapeHTML(nombre)}')" class="w-full text-left bg-red-50 text-red-700 p-3 rounded-lg font-bold hover:bg-red-100 border border-red-200 shadow-sm transition"><i class="fas fa-bomb w-6 text-center"></i> Destruir Empresa Permanentemente</button>`;
    }
    html += `</div>`;

    Swal.fire({
        title: `Mantenimiento: ${nombre}`,
        html: html,
        showConfirmButton: false,
        showCancelButton: true,
        cancelButtonText: 'Cerrar Administrador',
        customClass: { popup: 'rounded-2xl' }
    });
};

window.confirmarEliminacionDB = (id, nombre) => {
    Swal.fire({
        title: `¡ALERTA LETAL!`,
        html: `Vas a ELIMINAR <b>${nombre}</b> y su Base de Datos entera de MySQL.<br><br><b class="text-red-500">Esta acción no se puede deshacer.</b>`,
        icon: 'error',
        showCancelButton: true,
        confirmButtonColor: '#ef4444',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Sí, DESTRUIR TODO',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            Swal.fire({ title: 'Destruyendo...', allowOutsideClick: false, didOpen: () => { Swal.showLoading() } });
            const fd = new FormData();
            fd.append('action', 'eliminar_db');
            fd.append('csrf_token', window.csrfToken);
            fd.append('id_empresa', id);
            fetch('../backend/api/backend.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        Swal.fire('¡Eliminada!', 'Empresa borrada de la faz de la tierra.', 'success');
                        cargarTabla();
                    } else {
                        Swal.fire('Error', data.error, 'error');
                    }
                });
        }
    });
};

window.confirmarRegeneracion = (id, nombre) => {
    Swal.fire({
        title: '¿Regenerar Base de Datos?',
        html: `⚠️ <b>ADVERTENCIA DESTRUCTORA:</b> Estás a punto de resetear MySQL de <b>${nombre}</b>.<br><br>Se borrarán <b>TODOS</b> los registros operativos de este cliente.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ef4444',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Destruir y Regenerar',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            Swal.fire({title: 'Regenerando...', allowOutsideClick: false, didOpen: () => {Swal.showLoading()}});
            
            const fd = new FormData();
            fd.append('action', 'regenerar_db');
            fd.append('csrf_token', window.csrfToken);
            fd.append('id_empresa', id);
            
            fetch('../backend/api/backend.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    if(data.success) {
                        Swal.fire('¡Regenerada!', 'La base de datos volvió exitosamente a su estado de fábrica base.', 'success');
                        cargarTabla();
                    } else {
                        Swal.fire('Error Grave', data.error, 'error');
                    }
                });
        }
    });
};

function cargarLicencias() {
    const fd = new FormData();
    fd.append('action', 'listar_licencias');
    fd.append('csrf_token', window.csrfToken);
    fetch('../backend/api/backend.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            const tbody = document.getElementById('lista-licencias-tabla');
            if(!tbody) return;
            tbody.innerHTML = data.map(lic => {
                const estado = lic.usada == 1 
                    ? `<span class="px-2 py-1 bg-green-100 text-green-700 dark:bg-green-900/50 dark:text-green-400 text-xs rounded-full font-bold">Usada</span>`
                    : `<span class="px-2 py-1 bg-blue-100 text-blue-700 dark:bg-blue-900/50 dark:text-blue-400 text-xs rounded-full font-bold">Libre</span>`;
                return `
                <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50 transition border-b dark:border-slate-700">
                    <td class="p-4 font-mono font-bold text-slate-800 dark:text-slate-200">${escapeHTML(lic.codigo_licencia)}</td>
                    <td class="p-4 text-xs font-semibold uppercase text-slate-500 dark:text-slate-400">${escapeHTML(lic.tipo)}</td>
                    <td class="p-4 text-center font-bold text-slate-700 dark:text-slate-300">${lic.tipo === 'permanente' ? '∞' : escapeHTML(lic.dias_duracion) + ' días'}</td>
                    <td class="p-4 text-center">${estado}</td>
                    <td class="p-4 text-center text-xs text-slate-600 dark:text-slate-400">${escapeHTML(lic.nombre_empresa || '-')}</td>
                    <td class="p-4 text-center text-xs text-slate-500">${escapeHTML(lic.fecha_creacion)}</td>
                </tr>`;
            }).join('');
            
            actualizarSelectLicencias(data);
        });
}

function actualizarSelectLicencias(data) {
    const sel = document.getElementById('form-licencia');
    if (!sel) return;
    
    sel.innerHTML = '<option value="">Ninguna / Mantener Actual</option>';
    
    // Obtener licencias libres
    const libres = data.filter(l => l.usada == 0 || l.usada === '0');
    
    // Agrupar Permanentes
    const permanentes = libres.filter(l => l.tipo === 'permanente');
    if (permanentes.length > 0) {
        const og = document.createElement('optgroup');
        og.label = 'Licencias Permanentes (∞)';
        permanentes.forEach(l => {
            const opt = document.createElement('option');
            opt.value = l.codigo_licencia;
            opt.text = l.codigo_licencia;
            og.appendChild(opt);
        });
        sel.appendChild(og);
    }
    
    // Agrupar por días
    const temporales = libres.filter(l => l.tipo === 'temporal');
    const durations = [...new Set(temporales.map(l => parseInt(l.dias_duracion)))].sort((a,b)=>a-b);
    
    durations.forEach(dias => {
        const og = document.createElement('optgroup');
        let labelTag = dias + ' días';
        if(dias === 30) labelTag = '1 Mes (30 días)';
        else if(dias === 90) labelTag = '3 Meses (90 días)';
        else if(dias === 180) labelTag = '6 Meses (180 días)';
        else if(dias === 365 || dias === 366) labelTag = '1 Año';
        
        og.label = `Licencias Temporales - ${labelTag}`;
        
        const lics = temporales.filter(l => l.dias_duracion == dias);
        lics.forEach(l => {
            const opt = document.createElement('option');
            opt.value = l.codigo_licencia;
            opt.text = l.codigo_licencia;
            og.appendChild(opt);
        });
        sel.appendChild(og);
    });
}

window.generarLicenciaDialog = () => {
    Swal.fire({
        title: 'Generar Licencia',
        html: `
            <select id="swal-tipo" class="swal2-input" style="font-size: 14px;">
                <option value="14">Demo / Trial (14 días)</option>
                <option value="30" selected>1 Mes (30 días)</option>
                <option value="90">3 Meses (90 días)</option>
                <option value="180">6 Meses (180 días)</option>
                <option value="365">1 Año (365 días)</option>
                <option value="permanente">Permanente (∞)</option>
            </select>
        `,
        focusConfirm: false,
        preConfirm: () => {
            const val = document.getElementById('swal-tipo').value;
            let tipo = 'temporal';
            let dias = parseInt(val);
            if (val === 'permanente') { tipo = 'permanente'; dias = 0; }
            return { tipo, dias };
        }
    }).then((result) => {
        if (result.isConfirmed) {
            const fd = new FormData();
            fd.append('action', 'generar_licencia');
            fd.append('csrf_token', window.csrfToken);
            fd.append('tipo_licencia', result.value.tipo);
            fd.append('dias_duracion', result.value.dias);

            fetch('../backend/api/backend.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    if(data.success) {
                        Swal.fire({
                            icon: 'success',
                            title: '¡Licencia Generada!',
                            html: '<p class="font-mono text-lg bg-gray-100 p-2 rounded mt-2 select-all">' + data.codigo + '</p>',
                            confirmButtonText: 'Genial'
                        });
                        cargarLicencias();
                    } else {
                        Swal.fire('Error', data.error, 'error');
                    }
                });
        }
    });
};

// --- GESTIÓN DE DATOS (Firebase) ---

function escucharLeads() {
    const tbody = document.getElementById('tabla-leads-firebase');
    if(!tbody) return;
    const q = query(collection(db, "leads"), orderBy("fecha", "desc"));
    onSnapshot(q, (snapshot) => {
        tbody.innerHTML = '';
        let unreadCount = 0;
        
        snapshot.forEach((doc) => {
            const d = doc.data();
            if (d.atendido) return; // Omitir leads que ya fueron procesados
            
            unreadCount++;
            const fecha = d.fecha ? new Date(d.fecha.seconds * 1000).toLocaleString() : 'N/A';
            tbody.innerHTML += `
                <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50 transition border-b dark:border-slate-700 text-sm">
                    <td class="p-4 text-xs text-slate-500">${escapeHTML(fecha)}</td>
                    <td class="p-4"><div class="font-bold">${escapeHTML(d.nombre)}</div><div class="text-xs text-blue-500">${escapeHTML(d.empresa)}</div></td>
                    <td class="p-4"><div class="text-xs font-semibold">${escapeHTML(d.interes)}</div></td>
                    <td class="p-4 text-center"><span class="px-2 py-1 text-[10px] font-bold uppercase rounded-full bg-amber-100 text-amber-700">Pendiente</span></td>
                    <td class="p-4 text-center">
                        <button onclick="window.convertirLead('${doc.id}', ${JSON.stringify(d).replace(/"/g, '&quot;')})" 
                                class="bg-blue-600 text-white text-[10px] font-bold py-1.5 px-3 rounded-lg shadow-md hover:bg-blue-700 ${!window.hasPerm('leads_atender')?'opacity-50 cursor-not-allowed':''}" ${!window.hasPerm('leads_atender')?'disabled':''}>
                            PROCESAR
                        </button>
                    </td>
                </tr>`;
        });
        
        // Actualizar Badge en el UI
        const badgeElem = document.getElementById('leads-badge');
        if (badgeElem) {
            badgeElem.style.display = unreadCount > 0 ? 'flex' : 'none';
            badgeElem.innerText = unreadCount;
        }
    });
}

window.convertirLead = async (id, datos) => {
    try {
        await updateDoc(doc(db, "leads", id), { atendido: true });
    } catch(e) { console.error("Error al actualizar lead en Firebase:", e); }
    
    window.cambiarVista('empresas');
    window.abrirModalCrear();
    document.getElementById('form-nombre').value = datos.nombre || '';
    document.getElementById('form-direccion').value = `Interés: ${datos.interes}. Requerimientos: ${datos.requerimientos}`;
};

// --- TEMA (MODO OSCURO) ---
const themeToggleBtn = document.getElementById('theme-toggle');
if(themeToggleBtn) {
    themeToggleBtn.addEventListener('click', () => {
        const isDark = document.body.classList.toggle('dark');
        localStorage.setItem('theme', isDark ? 'dark' : 'light');
        actualizarIconoTema(isDark);
    });
}

function actualizarIconoTema(isDark) {
    const icon = document.getElementById('theme-icon');
    if(icon) icon.className = isDark ? 'fas fa-sun text-lg' : 'fas fa-moon text-lg';
}

// --- GESTIÓN DE USUARIOS Y AUDITORÍA ---
window.cargarUsuarios = () => {
    const fd = new FormData(); fd.append('action', 'listar_usuarios'); fd.append('csrf_token', window.csrfToken);
    fetch('../backend/api/backend.php', { method: 'POST', body: fd }).then(r=>r.json()).then(data => {
        const t = document.getElementById('lista-usuarios-tabla'); if(!t) return;
        t.innerHTML = data.map(u => {
            const isMe = u.username === 'admin';
            return `<tr>
                <td class="p-4 font-bold text-slate-800 dark:text-slate-200">${escapeHTML(u.username)}</td>
                <td class="p-4 text-center">
                    <span class="px-2 py-1 bg-${u.rol==='superadmin'?'emerald':'indigo'}-100 text-${u.rol==='superadmin'?'emerald':'indigo'}-700 text-xs rounded-full uppercase font-bold">${u.rol}</span>
                </td>
                <td class="p-4 text-xs font-mono text-slate-500 flex flex-wrap gap-1">${(u.rol === 'superadmin' ? 'ILIMITADO' : (u.permisos||'[]'))}</td>
                <td class="p-4 text-center text-xs">${u.created_at}</td>
                <td class="p-4 text-center">
                    <button onclick='window.abrirModalUsuario(${JSON.stringify(u).replace(/'/g, "\\'")})' class="text-blue-500 hover:text-blue-700 mr-2"><i class="fas fa-edit"></i></button>
                    ${!isMe ? `<button onclick="window.eliminarUsuario(${u.id}, '${escapeHTML(u.username)}')" class="text-red-500 hover:text-red-700"><i class="fas fa-trash"></i></button>` : ''}
                </td>
            </tr>`;
        }).join('');
    });
};

window.abrirModalUsuario = (u = null) => {
    document.getElementById('form-usu-id').value = u ? u.id : '';
    document.getElementById('form-usu-action').value = u ? 'editar_usuario' : 'crear_usuario';
    document.getElementById('form-usu-name').value = u ? u.username : '';
    document.getElementById('form-usu-name').readOnly = !!u;
    document.getElementById('form-usu-pass').value = '';
    document.getElementById('form-usu-rol').value = u ? u.rol : 'subadmin';
    document.getElementById('permisos-container').style.display = (u && u.rol === 'superadmin') ? 'none' : 'block';
    
    // Checkboxes
    document.querySelectorAll("input[name='permisos[]']").forEach(cb => cb.checked = false);
    if(u && u.permisos) {
        let pArr = []; try { pArr = JSON.parse(u.permisos); } catch(e){}
        pArr.forEach(p => { const bx = document.querySelector(`input[value="${p}"]`); if(bx) bx.checked = true; });
    }
    document.getElementById('modal-usuario').classList.remove('hidden');
};

window.cerrarModalUsuario = () => document.getElementById('modal-usuario').classList.add('hidden');

document.getElementById('form-usuario')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.target); fd.append('csrf_token', window.csrfToken);
    const targetUserId = fd.get('id_usuario');
    
    fetch('../backend/api/backend.php', { method: 'POST', body: fd }).then(r=>r.json()).then(async (d) => {
        if(d.success) { 
            window.cerrarModalUsuario(); 
            window.cargarUsuarios(); 
            Swal.fire('¡Listo!', 'Operador actualizado.', 'success'); 

            // Enviar señal de sincronización instantánea vía Firebase
            if (targetUserId) {
                try {
                    await setDoc(doc(db, "perms_sync", targetUserId.toString()), { 
                        updated_at: serverTimestamp() 
                    });
                } catch(e) { console.warn("Error enviando señal rbac:", e); }
            }
        } 
        else Swal.fire('Error', d.error, 'error');
    });
});

window.eliminarUsuario = (id, user) => {
    Swal.fire({title: `¿Eliminar ${user}?`, icon: 'warning', showCancelButton: true, confirmButtonText: 'Borrar'}).then(r => {
        if(r.isConfirmed) {
            const fd = new FormData(); fd.append('action', 'eliminar_usuario'); fd.append('csrf_token', window.csrfToken); fd.append('id_usuario', id);
            fetch('../backend/api/backend.php', {method: 'POST', body: fd}).then(r=>r.json()).then(d=>{
                if(d.success) window.cargarUsuarios(); else Swal.fire('Error', d.error, 'error');
            });
        }
    });
};

window.cargarAuditoria = () => {
    const fd = new FormData(); fd.append('action', 'listar_logs'); fd.append('csrf_token', window.csrfToken);
    fetch('../backend/api/backend.php', { method: 'POST', body: fd }).then(r=>r.json()).then(data => {
        const t = document.getElementById('lista-auditoria-tabla'); if(!t) return;
        t.innerHTML = data.map(L => `
            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800 transition border-b dark:border-slate-700">
                <td class="p-3 text-slate-500 min-w-max">${L.fecha}</td>
                <td class="p-3 text-center font-bold text-slate-500 shadow-sm"><span class="bg-slate-100 dark:bg-slate-900 rounded p-1">${L.ip}</span></td>
                <td class="p-3 font-bold text-slate-800 dark:text-slate-200">@${escapeHTML(L.operador)}</td>
                <td class="p-3 text-center font-bold text-blue-600 dark:text-blue-400">${escapeHTML(L.accion)}</td>
                <td class="p-3 bg-slate-50 dark:bg-slate-800/20">${escapeHTML(L.detalles)}</td>
            </tr>
        `).join('');
    });
};

window.cargarConexiones = () => {
    const fd = new FormData(); fd.append('action', 'listar_conexiones'); fd.append('csrf_token', window.csrfToken);
    fetch('../backend/api/backend.php', { method: 'POST', body: fd }).then(r=>r.json()).then(data => {
        const t = document.getElementById('lista-conexiones-tabla'); if(!t) return;
        t.innerHTML = data.map(L => `
            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800 transition border-b dark:border-slate-700">
                <td class="p-3 text-slate-500 min-w-max">${L.fecha}</td>
                <td class="p-3 font-bold text-blue-600 dark:text-blue-400">@${escapeHTML(L.usuario)}</td>
                <td class="p-3 text-center font-bold text-slate-500"><span class="bg-slate-100 dark:bg-slate-900 rounded p-1">${L.ip}</span></td>
                <td class="p-3 text-center text-xs">${escapeHTML(L.coordenadas)}</td>
                <td class="p-3"><i class="fas fa-globe-americas mr-1 text-slate-400"></i> ${escapeHTML(L.pais)}</td>
            </tr>
        `).join('');
    });
};

window.cargarAccesos = () => {
    const fd = new FormData(); fd.append('action', 'listar_accesos'); fd.append('csrf_token', window.csrfToken);
    fetch('../backend/api/backend.php', { method: 'POST', body: fd }).then(r=>r.json()).then(data => {
        const t = document.getElementById('lista-accesos-tabla'); if(!t) return;
        t.innerHTML = data.map(L => {
            const rowClass = L.exitoso == 1 ? 'border-l-4 border-l-emerald-500' : 'border-l-4 border-l-red-500 bg-red-50/30 dark:bg-red-900/10';
            const statusBadge = L.exitoso == 1 
                ? '<span class="px-2 py-1 bg-emerald-100 text-emerald-700 text-xs rounded-full font-bold">ACCESO PERMITIDO</span>'
                : '<span class="px-2 py-1 bg-red-100 text-red-700 text-xs rounded-full font-bold">ACCESO DENEGADO</span>';
            return `
            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50 transition border-b dark:border-slate-700 ${rowClass}">
                <td class="p-3 text-slate-500 min-w-max">${L.fecha}</td>
                <td class="p-3 font-bold text-slate-800 dark:text-slate-200">@${escapeHTML(L.intento_usuario)}</td>
                <td class="p-3 text-center font-bold text-slate-500"><span class="bg-slate-100 dark:bg-slate-900 rounded p-1">${L.ip}</span></td>
                <td class="p-3 text-center">${statusBadge}</td>
                <td class="p-3 text-xs font-semibold ${L.exitoso==1?'text-slate-500':'text-red-500'}">${escapeHTML(L.motivo)}</td>
            </tr>`;
        }).join('');
    });
};