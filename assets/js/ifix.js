// ifix.js - Módulo unificado para gestionar iFix

let dependencias = { marcas: [], categorias: [], familias: [], modelos: [] };

const gruposIfix = {
    'dev': {
        masterBtn: 'nav-ifix_grp_dev',
        tables: [
            { id: 'dev_tipos', label: 'Tipos de Servicio' },
            { id: 'dev_complejidades', label: 'Complejidades' }
        ]
    },
    'maint': {
        masterBtn: 'nav-ifix_grp_maint',
        tables: [
            { id: 'maint_equipos', label: 'Equipos Mantenimiento' }
        ]
    },
    'rep': {
        masterBtn: 'nav-ifix_grp_rep',
        tables: [
            { id: 'rep_marcas', label: 'Marcas' },
            { id: 'rep_categorias', label: 'Categorías' },
            { id: 'rep_familias', label: 'Familias' },
            { id: 'rep_modelos', label: 'Modelos' },
            { id: 'rep_fallas', label: 'Fallas' }
        ]
    },
    'leads': {
        masterBtn: null, // Leads uses individual sidebar buttons for now, or we can group them too
        tables: [
            { id: 'leads_cotizaciones', label: 'Cotizaciones' },
            { id: 'leads_reciclaje', label: 'Reciclaje' }
        ]
    }
};

document.addEventListener('DOMContentLoaded', () => {
    // Sobrescribir cambiarVista para interceptar iFix
    if (window.cambiarVista) {
        const oldCambiarVista = window.cambiarVista;
        window.cambiarVista = (vista) => {
            if (vista.startsWith('ifix_')) {
                localStorage.setItem('activeView', vista);
                document.querySelectorAll('.view-section').forEach(s => s.classList.remove('active'));
                
                const target = document.getElementById('view-ifix_generic');
                if(target) target.classList.add('active');

                // Quitar activos de nav
                document.querySelectorAll('.nav-btn').forEach(btn => {
                    btn.classList.remove('bg-blue-50', 'dark:bg-slate-800/80', 'border-blue-600', 'text-blue-700', 'dark:text-blue-400', 'bg-orange-50', 'border-orange-500', 'text-orange-600', 'dark:text-orange-400');
                    btn.classList.add('border-transparent', 'text-slate-700', 'dark:text-slate-200');
                });

                const tablaId = vista.replace('ifix_', '');
                let btnActivo = document.getElementById(`nav-${vista}`);
                
                // Si no hay botón específico (porque está colapsado en un grupo), buscar el botón del grupo
                if (!btnActivo) {
                    for (const gId in gruposIfix) {
                        const g = gruposIfix[gId];
                        if (g.tables.some(t => t.id === tablaId)) {
                            if (g.masterBtn) btnActivo = document.getElementById(g.masterBtn);
                            break;
                        }
                    }
                }

                if(btnActivo) {
                    btnActivo.classList.remove('border-transparent', 'text-slate-700', 'dark:text-slate-200');
                    btnActivo.classList.add('bg-orange-50', 'dark:bg-slate-800/80', 'border-orange-500', 'text-orange-600', 'dark:text-orange-400');
                }

                // Cargar datos
                window.cargarTablaIfix(tablaId);
            } else {
                oldCambiarVista(vista);
            }
        };
    }

    // Cargar dependencias globales (útiles para selects dinámicos)
    fetch('../backend/api/ifix_api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ action: 'obtener_deps', csrf_token: window.csrfToken })
    }).then(r => r.json()).then(data => {
        if(data.success) {
            dependencias.marcas = data.marcas || [];
            dependencias.categorias = data.categorias || [];
            dependencias.familias = data.familias || [];
            dependencias.modelos = data.modelos || [];
        }
    });

    // Evento de submit del modal ifix
    document.getElementById('form-ifix')?.addEventListener('submit', (e) => {
        e.preventDefault();
        
        let formData = new FormData(e.target);
        let idObj = formData.get('id');
        
        let obj = {};
        formData.forEach((val, key) => {
            if(key !== 'id') obj[key] = val;
        });

        let tabla = window.currentIfixTable;
        let config = configTablas[tabla];

        let fd = new URLSearchParams();
        fd.append('action', 'guardar');
        fd.append('csrf_token', window.csrfToken);
        fd.append('tabla', tabla);
        if(idObj) fd.append('id', idObj);

        // Filter out transient values (ui only)
        let filteredObj = {};
        for (let k in obj) {
            let col = config.cols.find(c => c.key === k);
            if (col && col.isTransient) continue;
            filteredObj[k] = obj[k];
        }

        fd.append('datos', JSON.stringify(filteredObj));

        fetch('../backend/api/ifix_api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: fd
        }).then(r => r.json()).then(res => {
            if(res.success) {
                Swal.fire('Guardado', 'Los datos se guardaron correctamente', 'success');
                window.cerrarModalIfix();
                window.cargarTablaIfix(tabla);
                
                // Refresh dependencias if changed model or brand
                if (tabla === 'rep_marcas' || tabla === 'rep_categorias' || tabla === 'rep_familias' || tabla === 'rep_modelos') {
                    fetch('../backend/api/ifix_api.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: new URLSearchParams({ action: 'obtener_deps', csrf_token: window.csrfToken })
                    }).then(r => r.json()).then(d => {
                        if(d.success) { dependencias.marcas = d.marcas||[]; dependencias.categorias = d.categorias||[]; dependencias.familias = d.familias||[]; dependencias.modelos = d.modelos||[]; }
                    });
                }
            } else {
                Swal.fire('Error', res.error || 'Hubo un problema al guardar', 'error');
            }
        });
    });
});

window.currentIfixTable = null;

// Configuraciones dinámicas de cada tabla (qué columnas mostrar y con qué nombre)
const configTablas = {
    'dev_complejidades': {
        title: 'Complejidades de Desarrollo',
        desc: 'Niveles de dificultad base para presupuestar apps',
        allowAdd: true,
        cols: [
            { key: 'key_name', label: 'KEY', type: 'text', hiddenShow: true, hiddenForm: true },
            { key: 'nombre', label: 'Nombre', type: 'text' },
            { key: 'multiplicador', label: 'Multiplicador', type: 'number', step: '0.1' }
        ]
    },
    'dev_tipos': {
        title: 'Tipos de Desarrollo',
        desc: 'Servicios de web & apps ofrecidos',
        allowAdd: true,
        cols: [
            { key: 'key_name', label: 'KEY', type: 'text', hiddenShow: true, hiddenForm: true },
            { key: 'nombre', label: 'Nombre del Servicio', type: 'text' },
            { key: 'precio_base', label: 'Precio Base ($)', type: 'number' }
        ]
    },
    'maint_equipos': {
        title: 'Equipos Mantenimiento',
        desc: 'Precios base para mantenimiento de equipos IT',
        allowAdd: true,
        cols: [
            { key: 'key_name', label: 'KEY', type: 'text', hiddenShow: true, hiddenForm: true },
            { key: 'nombre', label: 'Equipo', type: 'text' },
            { key: 'costo', label: 'Costo Limpieza', type: 'number' }
        ]
    },
    'rep_marcas': {
        title: 'Marcas de Reparación',
        desc: 'Marcas de dispositivos para el taller iFix',
        allowAdd: true,
        cols: [
            { key: 'key_name', label: 'KEY', type: 'text', hiddenShow: true, hiddenForm: true },
            { key: 'nombre', label: 'Marca', type: 'text' }
        ]
    },
    'rep_categorias': {
        title: 'Categorías de Equipos',
        desc: 'Clasificación primaria por marca (Ej: Celulares, Laptops)',
        allowAdd: true,
        cols: [
            { key: 'nombre', label: 'Categoría', type: 'text' },
            { key: 'key_name', label: 'KEY', type: 'text', hiddenShow: true, hiddenForm: true },
            { key: 'marca_nombre', label: 'Marca (Ref)', isVirtual: true },
            { key: 'marca_id', label: 'Pertenece a Marca', type: 'select_marca', hiddenShow: true }
        ]
    },
    'rep_familias': {
        title: 'Familias / Líneas',
        desc: 'Agrupaciones por categoría (Ej: iPhone Plus, MacBook Pro)',
        allowAdd: true,
        cols: [
            { key: 'nombre', label: 'Familia', type: 'text' },
            { key: 'key_name', label: 'KEY', type: 'text', hiddenShow: true, hiddenForm: true },
            { key: 'categoria_nombre', label: 'Categoría (Ref)', isVirtual: true },
            { key: 'marca_nombre', label: 'Marca (Ref)', isVirtual: true },
            { key: 'marca_id', label: 'Filtro Marca', type: 'select_marca_cascada', hiddenShow: true, isTransient: true },
            { key: 'categoria_id', label: 'Pertenece a Categoría', type: 'select_categoria', hiddenShow: true }
        ]
    },
    'rep_modelos': {
        title: 'Modelos de Reparación',
        desc: 'Modelos de teléfonos/consolas/PCs y su familia',
        allowAdd: true,
        cols: [
            { key: 'equipo_nombre', label: 'Modelo', type: 'text' },
            { key: 'key_name', label: 'KEY', type: 'text', hiddenShow: true, hiddenForm: true },
            { key: 'familia_nombre', label: 'Familia (Ref)', isVirtual: true },
            { key: 'categoria_nombre', label: 'Categ (Ref)', isVirtual: true },
            { key: 'marca_nombre', label: 'Marca (Ref)', isVirtual: true },
            { key: 'marca_id', label: 'Filtro Marca', type: 'select_marca_cascada', hiddenShow: true },
            { key: 'categoria_id', label: 'Filtro Categoría', type: 'select_categoria_cascada', hiddenShow: true },
            { key: 'familia_id', label: 'Pertenece a Familia', type: 'select_familia', hiddenShow: true }
        ]
    },
    'rep_fallas': {
        title: 'Fallas Técnicas (Stock)',
        desc: 'Tipos de reparación por modelo exacto',
        allowAdd: true,
        cols: [
            { key: 'descripcion', label: 'Descripción de Falla', type: 'text' },
            { key: 'key_name', label: 'Falla (KEY)', type: 'text', hiddenShow: true, hiddenForm: true },
            { key: 'costo_diagnostico', label: 'Revisión / Diagnóstico ($)', type: 'number', step: '0.01' },
            { key: 'costo_refaccion', label: 'Costo Pieza ($)', type: 'number', step: '0.01' },
            { key: 'costo_mano_obra', label: 'Mano de Obra ($)', type: 'number', step: '0.01' },
            { key: 'modelo_nombre', label: 'Modelo (Ref)', isVirtual: true },
            { key: 'familia_nombre', label: 'Familia (Ref)', isVirtual: true },
            { key: 'marca_id', label: 'Filtro Marca', type: 'select_marca_cascada', hiddenShow: true, isTransient: true },
            { key: 'categoria_id', label: 'Filtro Categoría', type: 'select_categoria_cascada', hiddenShow: true, isTransient: true },
            { key: 'familia_id', label: 'Filtro Familia', type: 'select_familia_cascada', hiddenShow: true, isTransient: true },
            { key: 'modelo_id', label: 'Aplica a Modelo', type: 'select_modelo', hiddenShow: true }
        ]
    },
    'leads_cotizaciones': {
        title: 'Cotizaciones Solicitadas',
        desc: 'Prospectos que han cotizado por iFix web',
        allowAdd: false,
        isLeadView: true,
        cols: [
            { key: 'fecha_registro', label: 'Fecha' },
            { key: 'nombre', label: 'CLiente' },
            { key: 'telefono', label: 'Teléfono' },
            { key: 'servicio_tipo', label: 'Servicio' },
            { key: 'equipo', label: 'Equipo' },
            { key: 'problema', label: 'Problema' },
            { key: 'total_estimado', label: 'Estimado' }
        ]
    },
    'leads_reciclaje': {
        title: 'Programa de Reciclaje Ecológico',
        desc: 'Personas interesadas en entregar desechos electrónicos',
        allowAdd: false,
        isLeadView: true,
        cols: [
            { key: 'fecha_registro', label: 'Fecha' },
            { key: 'nombre', label: 'Cliente' },
            { key: 'telefono', label: 'Teléfono' },
            { key: 'tipo_equipo', label: 'Tipo' },
            { key: 'estado', label: 'Estado' },
            { key: 'solicita_recoleccion', label: 'Recolecta' }
        ]
    }
};

window.cargarTablaIfix = (tabla) => {
    window.currentIfixTable = tabla;
    let config = configTablas[tabla];
    
    document.getElementById('ifix_title').innerText = config.title;
    document.getElementById('ifix_subtitle').innerText = config.desc;

    // Renderizar TABS si pertenece a un grupo
    let headerContainer = document.getElementById('ifix_title').parentElement;
    let existingTabs = document.getElementById('ifix_tabs_container');
    if (existingTabs) existingTabs.remove();

    let grupoActual = null;
    let gid = null;
    for (const gId in gruposIfix) {
        if (gruposIfix[gId].tables.some(t => t.id === tabla)) {
            grupoActual = gruposIfix[gId];
            gid = gId;
            break;
        }
    }

    if (grupoActual) {
        let tabsHtml = `<div id="ifix_tabs_container" class="flex flex-wrap gap-2 mt-4 border-b border-slate-100 dark:border-slate-800 pb-4">`;
        grupoActual.tables.forEach(t => {
            // RBAC: Solo mostrar si tiene permiso de ver esa rama del grupo
            if (window.hasPerm(`ifix_ver_${gid}`)) {
                let activeClass = t.id === tabla ? 'bg-orange-500 text-white shadow-orange-500/20' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700';
                tabsHtml += `<button onclick="window.cargarTablaIfix('${t.id}')" class="px-4 py-1.5 rounded-full text-xs font-bold transition-all shadow-sm ${activeClass}">${t.label}</button>`;
            }
        });
        tabsHtml += `</div>`;
        headerContainer.insertAdjacentHTML('afterend', tabsHtml);
    }

    // RBAC: Botón Añadir
    const btnAdd = document.getElementById('btn-crear-ifix');
    if (btnAdd) {
        if (config.allowAdd && window.hasPerm('ifix_crear')) {
            btnAdd.style.display = 'flex';
        } else {
            btnAdd.style.display = 'none';
        }
    }
    
    // Quitar filtro si existe previo
    let existingFilter = document.getElementById('ifix_filter_wrapper');
    if (existingFilter) existingFilter.remove();

    if (config.isLeadView) {
        let div = document.createElement('div');
        div.id = 'ifix_filter_wrapper';
        div.innerHTML = `
            <select id="ifix_filtro_atendido" onchange="window.cargarTablaIfix('${tabla}')" class="bg-white border text-sm font-bold border-slate-200 text-slate-700 rounded-lg p-2.5 outline-none dark:bg-slate-800 dark:border-slate-700 dark:text-white focus:ring-2 focus:ring-emerald-500 shadow-sm cursor-pointer">
                <option value="0">Pendientes (No Atendidas)</option>
                <option value="1">Historial (Atendidas)</option>
            </select>
        `;
        document.getElementById('btn-crear-ifix').parentElement.appendChild(div);
    }

    // Cabeceras
    let thead = window.document.getElementById('ifix_table_head');
    let theadHTML = '';
    config.cols.forEach(c => {
        if(!c.hiddenShow) theadHTML += `<th class="p-4">${c.label}</th>`;
    });
    theadHTML += `<th class="p-4 text-center">Acciones</th>`;
    thead.innerHTML = theadHTML;

    // Body loader
    let tbody = document.getElementById('ifix_table_body');
    tbody.innerHTML = `<tr><td colspan="10" class="p-4 text-center"><i class="fas fa-spinner fa-spin text-gray-400"></i> Cargando...</td></tr>`;

    let fd = new URLSearchParams();
    fd.append('action', 'listar');
    fd.append('tabla', tabla);
    fd.append('csrf_token', window.csrfToken);

    if (config.isLeadView) {
        let val = document.getElementById('ifix_filtro_atendido') ? document.getElementById('ifix_filtro_atendido').value : '0';
        fd.append('filtro_atendido', val);
    }

    fetch('../backend/api/ifix_api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: fd
    }).then(r => r.json()).then(res => {
        if (res.success) {
            let trs = '';
            res.data.forEach(row => {
                let tds = '';
                config.cols.forEach(c => {
                    if(!c.hiddenShow) {
                        let val = row[c.key] || '';
                        if (c.key === 'solicita_recoleccion') val = val == '1' ? '<span class="text-emerald-500 font-bold">Sí</span>' : 'No';
                        if (c.key === 'costo' || c.key === 'precio_base' || c.key.includes('costo_')) val = '$' + val;
                        tds += `<td class="p-4">${val}</td>`;
                    }
                });
                
                // Botones de acción dinámicos según permisos RBAC
                let actions = '';
                if (config.isLeadView) {
                    if (window.hasPerm('leads_atender')) {
                        let isAtendido = document.getElementById('ifix_filtro_atendido') && document.getElementById('ifix_filtro_atendido').value === '1';
                        if (!isAtendido) {
                            actions = `<button onclick='window.atenderLeadIfix(${JSON.stringify(row).replace(/'/g, "&#39;")})' class="bg-emerald-100 text-emerald-700 hover:bg-emerald-50 hover:text-emerald-800 px-3 py-2 rounded-lg transition shadow-sm font-bold mr-2"><i class="fab fa-whatsapp"></i> Atender</button>`;
                        }
                    }
                } else {
                    if (window.hasPerm('ifix_editar')) {
                        actions += `<button onclick='window.abrirModalIfix(${JSON.stringify(row).replace(/'/g, "&#39;")})' class="bg-slate-100 text-slate-600 hover:bg-orange-500 hover:text-white p-2 rounded-lg transition dark:bg-slate-800 dark:text-slate-400 mr-2"><i class="fas fa-edit"></i></button>`;
                    }
                    if (window.hasPerm('ifix_eliminar')) {
                        actions += `<button onclick="window.eliminarRegistroIfix('${tabla}', ${row.id})" class="text-red-500 hover:text-red-700 bg-red-50 hover:bg-red-100 dark:bg-red-900/20 dark:hover:bg-red-900/40 p-2 rounded-lg transition"><i class="fas fa-trash"></i></button>`;
                    }
                }
                
                if (!actions) actions = '<span class="text-slate-400 italic text-xs">Sin permisos</span>';

                trs += `<tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50 transition border-b dark:border-slate-700">${tds}<td class="p-4 text-center min-w-[120px]">${actions}</td></tr>`;
            });
            if (res.data.length === 0) trs = `<tr><td colspan="10" class="p-4 text-center text-slate-500">No hay registros</td></tr>`;
            tbody.innerHTML = trs;
        } else {
            tbody.innerHTML = `<tr><td colspan="10" class="p-4 text-center text-red-500">Error: ${res.error}</td></tr>`;
        }
    });
};

window.abrirModalIfix = (datos = null) => {
    let tabla = window.currentIfixTable;
    let config = configTablas[tabla];
    
    document.getElementById('form-ifix').reset();
    document.getElementById('form-ifix-id').value = datos ? datos.id : '';
    document.getElementById('modal-ifix-titulo').innerText = datos ? 'Editar Registro' : 'Nuevo Registro';

    let content = document.getElementById('ifix-form-content');
    content.innerHTML = '';

    config.cols.forEach(c => {
        if(c.isVirtual) return; // Virtual cols are view-only
        if(c.hiddenForm) return; // Cols hidden from forms visually
        
        let fieldHtml = '';
        let inputVal = datos ? (datos[c.key] || '') : '';
        
        if (c.type === 'select_marca' || c.type === 'select_marca_cascada') {
            let options = '<option value="">Selecciona Marca</option>';
            dependencias.marcas.forEach(m => {
                options += `<option value="${m.id}" ${inputVal == m.id ? 'selected' : ''}>${m.nombre}</option>`;
            });
            let oc = c.type === 'select_marca_cascada' ? `onchange="window.ifixUpdateCategorias(this.value)"` : '';
            fieldHtml = `<select name="${c.key}" id="ifix_sel_${c.key}" ${oc} required class="bg-slate-50 border border-slate-200 text-slate-900 text-sm rounded-lg w-full p-2.5 outline-none dark:bg-slate-900 dark:border-slate-600 dark:text-white">${options}</select>`;
        } else if (c.type === 'select_categoria' || c.type === 'select_categoria_cascada') {
            let options = '<option value="">Selecciona Categoría</option>';
            dependencias.categorias.forEach(m => {
                if(!datos || m.marca_id == datos.marca_id) {
                     options += `<option value="${m.id}" ${inputVal == m.id ? 'selected' : ''}>${m.nombre}</option>`;
                }
            });
            let oc = c.type === 'select_categoria_cascada' ? `onchange="window.ifixUpdateFamilias(this.value)"` : '';
            fieldHtml = `<select name="${c.key}" id="ifix_sel_${c.key}" ${oc} required class="bg-slate-50 border border-slate-200 text-slate-900 text-sm rounded-lg w-full p-2.5 outline-none dark:bg-slate-900 dark:border-slate-600 dark:text-white">${options}</select>`;
        } else if (c.type === 'select_familia' || c.type === 'select_familia_cascada') {
            let options = '<option value="">Selecciona Familia</option>';
            dependencias.familias.forEach(m => {
                if(!datos || m.categoria_id == datos.categoria_id) {
                     options += `<option value="${m.id}" ${inputVal == m.id ? 'selected' : ''}>${m.nombre}</option>`;
                }
            });
            let oc = c.type === 'select_familia_cascada' ? `onchange="window.ifixUpdateModelos(this.value)"` : '';
            fieldHtml = `<select name="${c.key}" id="ifix_sel_${c.key}" ${oc} required class="bg-slate-50 border border-slate-200 text-slate-900 text-sm rounded-lg w-full p-2.5 outline-none dark:bg-slate-900 dark:border-slate-600 dark:text-white">${options}</select>`;
        } else if (c.type === 'select_modelo') {
            let options = '<option value="">Selecciona Modelo</option>';
            dependencias.modelos.forEach(m => {
                if(!datos || m.familia_id == datos.familia_id) {
                     options += `<option value="${m.id}" ${inputVal == m.id ? 'selected' : ''}>${m.equipo_nombre}</option>`;
                }
            });
            fieldHtml = `<select name="${c.key}" id="ifix_sel_${c.key}" required class="bg-slate-50 border border-slate-200 text-slate-900 text-sm rounded-lg w-full p-2.5 outline-none dark:bg-slate-900 dark:border-slate-600 dark:text-white">${options}</select>`;
        } else {
            let addAttr = c.step ? `step="${c.step}"` : '';
            fieldHtml = `<input type="${c.type || 'text'}" name="${c.key}" value="${inputVal}" required ${addAttr} autocomplete="off" class="bg-slate-50 border border-slate-200 text-slate-900 text-sm rounded-lg w-full p-2.5 outline-none dark:bg-slate-900 dark:border-slate-600 dark:text-white">`;
        }

        content.innerHTML += `
            <div>
                <label class="block mb-1 text-xs font-bold text-slate-700 dark:text-slate-300 uppercase">${c.label}</label>
                ${fieldHtml}
            </div>
        `;
    });

    document.getElementById('modal-ifix').classList.remove('hidden');
};

window.cerrarModalIfix = () => {
    document.getElementById('modal-ifix').classList.add('hidden');
};

window.editarIfixRow = (row) => {
    window.abrirModalIfix(row);
};

window.eliminarIfixRow = (id) => {
    Swal.fire({
        title: '¿Estás seguro?',
        text: 'Vas a eliminar este registro permanentemente.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ea580c',
        cancelButtonColor: '#94a3b8',
        confirmButtonText: 'Sí, borrar',
        cancelButtonText: 'Cancelar'
    }).then((r) => {
        if(r.isConfirmed) {
            let fd = new URLSearchParams();
            fd.append('action', 'eliminar');
            fd.append('tabla', window.currentIfixTable);
            fd.append('id', id);
            fd.append('csrf_token', window.csrfToken);
            
            fetch('../backend/api/ifix_api.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: fd
            }).then(r => r.json()).then(res => {
                if(res.success) {
                    Swal.fire('¡Eliminado!', 'El registro fue borrado.', 'success');
                    window.cargarTablaIfix(window.currentIfixTable);
                } else {
                    Swal.fire('Error', res.error, 'error');
                }
            });
        }
    });
};

window.atenderLeadIfix = (row) => {
    let id = row.id;
    let telefono = row.telefono;
    let nombre = row.nombre;
    let tabla = window.currentIfixTable;

    let pre_msg = '';
    
    if (tabla === 'leads_cotizaciones') {
        let s_tipo = (row.servicio_tipo || '').toLowerCase();
        let keyword = s_tipo.includes('mantenimiento') ? 'mantenimiento' : 
                      (s_tipo.includes('desarrollo') || s_tipo.includes('software') ? 'desarrollo de software' : 'reparación');
        
        pre_msg = `¡Hola ${nombre}! 👋 Hemos recibido tu solicitud de cotización para tu servicio de ${keyword}. Aquí tienes el resumen de lo que nos enviaste:\n\n📱 *Equipo:* ${row.equipo || 'No especificado'}\n⚠️ *Problema:* ${row.problema || 'No especificado'}\n🛠️ *Servicio:* ${row.servicio_tipo || 'No especificado'}\n\n¿Los datos son correctos? Por favor, confirma este mensaje para poder agendar tu cita y ayudarte lo más pronto posible. 📅\n\n_(Si no solicitaste este servicio, simplemente ignora este mensaje)._`;
    } else {
        pre_msg = `¡Hola ${nombre}! 👋 Hemos recibido tu solicitud para participar en nuestro programa de reciclaje ecológico ♻️. ¡Gracias por ayudar al planeta!\n\nAquí tienes el resumen de tu solicitud:\n\n📱 *Equipo a desechar:* ${row.tipo_equipo || 'No especificado'}\n📉 *Estado actual:* ${row.estado || 'No especificado'}\n🚚 *Requiere recolección:* ${row.solicita_recoleccion == 1 ? 'Sí' : 'No'}\n\n¿Los datos son correctos? Por favor, confirma este mensaje para coordinar la entrega o recolección. 📆\n\n_(Si no solicitaste esto, simplemente ignora este mensaje)._`;
    }

    Swal.fire({
        title: 'Atender Prospecto',
        html: `
            <div class="text-left mt-4 text-sm">
                <p class="mb-2 font-bold text-slate-700 dark:text-slate-300">Mensaje para ${nombre} (WA: ${telefono}):</p>
                <textarea id="wa-mensaje" class="w-full p-3 border rounded-lg bg-slate-50 outline-none text-slate-700 border-slate-300 focus:border-emerald-500 dark:bg-slate-800 dark:text-white dark:border-slate-600 custom-scrollbar" rows="8">${pre_msg}</textarea>
            </div>
        `,
        icon: 'info',
        showCancelButton: true,
        confirmButtonColor: '#10b981',
        cancelButtonColor: '#94a3b8',
        confirmButtonText: '<i class="fab fa-whatsapp"></i> Enviar Whatsapp',
        cancelButtonText: 'Cancelar'
    }).then((r) => {
        if(r.isConfirmed) {
            let msg = document.getElementById('wa-mensaje').value;
            // Limpiar teléfono
            let cleanPhone = telefono.replace(/\\D/g, '');
            if (cleanPhone.length === 10) cleanPhone = '52' + cleanPhone;
            
            // Abrir Whatsapp
            window.open(`https://wa.me/${cleanPhone}?text=${encodeURIComponent(msg)}`, '_blank');
            
            // Marcar atendido en DB
            let fd = new URLSearchParams();
            fd.append('action', 'atender_lead');
            fd.append('tabla', window.currentIfixTable);
            fd.append('id', id);
            fd.append('csrf_token', window.csrfToken);
            
            fetch('../backend/api/ifix_api.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: fd
            }).then(r => r.json()).then(res => {
                if(res.success) {
                    Swal.fire('¡Éxito!', 'El lead ha sido movido a Historial de Atendidos.', 'success');
                    window.cargarTablaIfix(window.currentIfixTable);
                } else {
                    Swal.fire('Error DB', res.error, 'error');
                }
            });
        }
    });
};

window.ifixUpdateCategorias = (marca_id) => {
    let target = document.getElementById('ifix_sel_categoria_id');
    if(!target) return;
    target.innerHTML = '<option value="">Selecciona Categoría</option>';
    dependencias.categorias.forEach(m => {
        if(m.marca_id == marca_id) {
            target.innerHTML += `<option value="${m.id}">${m.nombre}</option>`;
        }
    });
    // Trigger reset on next
    let next = document.getElementById('ifix_sel_familia_id');
    if(next) { next.innerHTML = '<option value="">Selecciona Familia</option>'; window.ifixUpdateFamilias(''); }
};

window.ifixUpdateFamilias = (cat_id) => {
    let target = document.getElementById('ifix_sel_familia_id');
    if(!target) return;
    target.innerHTML = '<option value="">Selecciona Familia</option>';
    dependencias.familias.forEach(m => {
        if(m.categoria_id == cat_id) {
            target.innerHTML += `<option value="${m.id}">${m.nombre}</option>`;
        }
    });
    // Trigger reset on next
    let next = document.getElementById('ifix_sel_modelo_id');
    if(next) { next.innerHTML = '<option value="">Selecciona Modelo</option>'; }
};

window.ifixUpdateModelos = (fam_id) => {
    let target = document.getElementById('ifix_sel_modelo_id');
    if(!target) return;
    target.innerHTML = '<option value="">Selecciona Modelo</option>';
    dependencias.modelos.forEach(m => {
        if(m.familia_id == fam_id) {
            target.innerHTML += `<option value="${m.id}">${m.equipo_nombre}</option>`;
        }
    });
};
