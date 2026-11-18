/**
 * JavaScript del Sistema de Observaciones REM
 * Manejo de llamadas AJAX, modales, formularios, y UI
 */

// Configuración global
const API_BASE = window.location.pathname.split('/').slice(0, -1).join('/') + '/api';
let currentYear = new Date().getFullYear();

// === CountUp helper for [data-countup] elements ===
function initCountUp(el) {
    if (!el) return;
    const target = parseFloat(el.getAttribute('data-countup')) || 0;
    if (target === 0) {
        el.textContent = '0';
        return;
    }
    const duration = 900;
    const start = performance.now();
    function step(now) {
        const progress = Math.min((now - start) / duration, 1);
        const eased = 1 - Math.pow(1 - progress, 3);
        const value = Math.round(target * eased);
        el.textContent = value.toLocaleString('es-CL');
        if (progress < 1) {
            requestAnimationFrame(step);
        } else {
            el.textContent = target.toLocaleString('es-CL');
        }
    }
    requestAnimationFrame(step);
}

document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-countup]').forEach(initCountUp);
});

// Función auxiliar para hacer peticiones fetch
async function fetchAPI(endpoint, options = {}) {
    try {
        const headers = {
            'Content-Type': 'application/json',
            ...options.headers
        };

        // Agregar token CSRF para métodos modificadores
        const method = options.method || 'GET';
        if (['POST', 'PUT', 'DELETE'].includes(method.toUpperCase())) {
            const csrfToken = getCsrfToken();
            if (csrfToken) {
                headers['X-CSRF-TOKEN'] = csrfToken;
            }
        }

        const response = await fetch(`${API_BASE}/${endpoint}`, {
            ...options,
            headers
        });

        const data = await response.json();

        if (!response.ok) {
            throw new Error(data.message || 'Error en la petición');
        }

        return data;
    } catch (error) {
        console.error('Error en fetchAPI:', error);
        throw error;
    }
}

// Obtener token CSRF del meta tag
function getCsrfToken() {
    const metaTag = document.querySelector('meta[name="csrf-token"]');
    return metaTag ? metaTag.getAttribute('content') : null;
}

// Modales gestionados por Bootstrap 5 (data-bs-toggle, data-bs-target)
// Loading state
function showLoading(containerId = 'loading-overlay') {
    const overlay = document.getElementById(containerId);
    if (overlay) overlay.classList.remove('loading-overlay--hidden');
}

function hideLoading(containerId = 'loading-overlay') {
    const overlay = document.getElementById(containerId);
    if (overlay) overlay.classList.add('loading-overlay--hidden');
}

// Mostrar mensajes de éxito/error - usando toasts nativos de Bootstrap 5
function showMessage(message, type = 'success') {
    if (type === 'success') {
        showSuccess(message);
    } else if (type === 'error') {
        showError(message);
    } else if (type === 'warning') {
        showWarning(message);
    } else {
        showInfo(message);
    }
}

function _showToast(message, type) {
    const config = {
        success: { bg: 'bg-success', icon: '<i class="ti ti-circle-check"></i>' },
        error: { bg: 'bg-danger', icon: '<i class="ti ti-circle-x"></i>' },
        warning: { bg: 'bg-warning', icon: '<i class="ti ti-alert-triangle"></i>' },
        info: { bg: 'bg-info', icon: '<i class="ti ti-info-circle"></i>' }
    };
    const c = config[type] || config.info;
    const autohide = type !== 'error';
    const delay = type === 'error' ? 0 : 4000;

    const container = document.getElementById('toastContainer');
    if (!container) return;

    const toastEl = document.createElement('div');
    toastEl.className = `toast align-items-center text-white ${c.bg} border-0`;
    toastEl.setAttribute('role', 'alert');
    toastEl.setAttribute('aria-live', 'assertive');
    toastEl.setAttribute('aria-atomic', 'true');
    toastEl.innerHTML = `
        <div class="d-flex">
            <div class="toast-body d-flex align-items-center gap-2">
                <span class="fw-bold">${c.icon}</span>
                <span>${message}</span>
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Cerrar"></button>
        </div>`;

    container.appendChild(toastEl);
    const toast = new bootstrap.Toast(toastEl, { autohide, delay });
    toast.show();
    toastEl.addEventListener('hidden.bs.toast', () => toastEl.remove());
}

function showSuccess(message) { _showToast(message, 'success'); }
function showError(message) { _showToast(message, 'error'); }
function showWarning(message) { _showToast(message, 'warning'); }
function showInfo(message) { _showToast(message, 'info'); }

// Formatear fecha
function formatDate(dateString) {
    const date = new Date(dateString);
    return date.toLocaleDateString('es-CL', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit'
    });
}

// Formatear fecha y hora
function formatDateTime(dateString) {
    const date = new Date(dateString);
    return date.toLocaleString('es-CL', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit'
    });
}

// Cambiar año
async function changeYear(year) {
    try {
        // Actualizar año en la sesión del servidor
        await fetchAPI('auth.php?action=change_year', {
            method: 'POST',
            body: JSON.stringify({ year: parseInt(year) })
        });

        currentYear = year;
        // Recargar la página con el nuevo año
        window.location.href = `?page=${getCurrentPage()}&year=${year}`;
    } catch (error) {
        console.error('Error al cambiar año:', error);
        // Aún así intentar recargar
        window.location.href = `?page=${getCurrentPage()}&year=${year}`;
    }
}

// Obtener página actual
function getCurrentPage() {
    const params = new URLSearchParams(window.location.search);
    return params.get('page') || 'dashboard';
}

// Sanitizar HTML (prevenir XSS)
function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// Logout
async function logout(event) {
    if (event) event.preventDefault();
    const fallbackUrl = 'index.php?logout=1';
    if (confirm('¿Está seguro que desea cerrar sesión?')) {
        try {
            await fetchAPI('auth.php?action=logout', { method: 'POST' });
            window.location.href = './index.php';
        } catch (error) {
            window.location.href = fallbackUrl;
        }
    }
    return false;
}

// Inicializar tooltips y otros componentes al cargar
document.addEventListener('DOMContentLoaded', function () {
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.map(function (el) {
        return new bootstrap.Tooltip(el);
    });
    initNotifications();
});

async function initNotifications() {
    const notifList = document.getElementById('notifList');
    const notifDot = document.querySelector('.notif-dot');
    const markRead = document.getElementById('markNotificationsRead');
    if (!notifList || !notifDot) return;

    async function loadNotifications() {
        try {
            const response = await fetchAPI('notifications.php?action=list');
            const data = response.data || { unread: 0, items: [] };
            notifDot.textContent = data.unread || 0;
            notifDot.classList.toggle('d-none', !data.unread);

            const pendingGroups = data.pending_groups || [];
            const items = data.items || [];

            if (pendingGroups.length === 0 && items.length === 0) {
                notifList.innerHTML = `
                    <div class="notif-item">
                        <i class="ti ti-info-circle"></i>
                        <div>
                            <div class="notif-title">Sin notificaciones nuevas</div>
                            <div class="notif-time">Aquí aparecerán los avisos relevantes del sistema.</div>
                        </div>
                    </div>`;
                return;
            }

            const pendingHtml = pendingGroups.length > 0 ? `
                <div class="notif-section-title">Pendientes por registrador</div>
                ${pendingGroups.map(group => {
                    const colorIndex = Math.abs(parseInt(group.registrador_id, 10) || 0) % 10;
                    const total = parseInt(group.total_pendientes, 10) || 0;
                    const label = total === 1 ? 'observación pendiente' : 'observaciones pendientes';
                    return `
                        <a class="notif-item notif-pending-item text-decoration-none" href="?page=supervision">
                            <span class="notif-registrador-dot notif-color-${colorIndex}" aria-hidden="true"></span>
                            <div>
                                <div class="notif-title">${escapeHtmlGlobal(group.registrador_nombre || group.registrador_username || 'Registrador')}</div>
                                <div class="notif-time"><strong>${total}</strong> ${label}</div>
                                <div class="notif-time">${escapeHtmlGlobal(group.comunas || 'Sin comunas asociadas')}</div>
                            </div>
                        </a>`;
                }).join('')}
            ` : '';

            const itemsHtml = items.length > 0 ? `
                ${pendingGroups.length > 0 ? '<div class="notif-section-title">Otras notificaciones</div>' : ''}
                ${items.map(item => `
                    <a class="notif-item text-decoration-none ${item.leida == 0 ? 'fw-semibold' : ''}" href="${item.url || '#'}" data-notification-id="${item.id}">
                        <i class="ti ${item.leida == 0 ? 'ti-bell-ringing' : 'ti-bell'}"></i>
                        <div>
                            <div class="notif-title">${escapeHtmlGlobal(item.titulo)}</div>
                            <div class="notif-time">${escapeHtmlGlobal(item.mensaje)}</div>
                        </div>
                    </a>
                `).join('')}
            ` : '';

            notifList.innerHTML = pendingHtml + itemsHtml;
        } catch (error) {
            notifList.innerHTML = '<div class="notif-item text-danger">No se pudieron cargar las notificaciones.</div>';
        }
    }

    notifList.addEventListener('click', async function (event) {
        const item = event.target.closest('[data-notification-id]');
        if (!item) return;
        try {
            await fetchAPI('notifications.php?action=read', {
                method: 'POST',
                body: JSON.stringify({ id: item.dataset.notificationId })
            });
        } catch (error) { /* no bloquear navegación */ }
    });

    if (markRead) {
        markRead.addEventListener('click', async function (event) {
            event.preventDefault();
            try {
                await fetchAPI('notifications.php?action=read_all', { method: 'POST', body: '{}' });
                loadNotifications();
            } catch (error) {
                showError(error.message || 'No se pudieron marcar las notificaciones');
            }
        });
    }

    loadNotifications();
}

function escapeHtmlGlobal(text) {
    const div = document.createElement('div');
    div.textContent = text || '';
    return div.innerHTML;
}

// ============================================
// Descarga de exportaciones (Excel / PDF)
// ============================================

/**
 * Abre o descarga un archivo generado por el servidor avisando al usuario si algo falla.
 *
 * Antes se usaba window.open() a ciegas: si el servidor respondia un error o el
 * bloqueador de ventanas emergentes intervenia, el usuario solo veia una pestana
 * en blanco. Aqui se pide el archivo por fetch, se comprueba lo que llego y solo
 * despues se abre.
 *
 * @param {string} url        endpoint de exportacion con sus parametros
 * @param {object} [opciones] { boton: HTMLElement, nombre: string, textoCargando: string }
 */
async function descargarArchivo(url, opciones = {}) {
    const boton = opciones.boton || null;
    const etiquetaOriginal = boton ? boton.innerHTML : null;

    // Navegadores sin fetch/Blob: se cae al comportamiento clasico.
    if (typeof fetch !== 'function' || typeof Blob === 'undefined' || !window.URL || !URL.createObjectURL) {
        const ventana = window.open(url, '_blank');
        if (!ventana) {
            showError('Su navegador bloqueó la ventana emergente. Permita las ventanas emergentes para este sitio e intente de nuevo.');
        }
        return;
    }

    try {
        if (boton) {
            boton.disabled = true;
            boton.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>' +
                (opciones.textoCargando || 'Generando…');
        }

        const respuesta = await fetch(url, { credentials: 'same-origin' });
        const tipo = (respuesta.headers.get('Content-Type') || '').toLowerCase();

        // El servidor responde HTML/JSON cuando no hay datos o algo fallo.
        if (!respuesta.ok || tipo.includes('text/html') || tipo.includes('application/json')) {
            const texto = await respuesta.text();
            let mensaje = '';

            if (tipo.includes('application/json')) {
                try { mensaje = (JSON.parse(texto) || {}).message || ''; } catch (e) { mensaje = ''; }
            } else {
                // La pagina de aviso trae el motivo en el primer <p>.
                const doc = new DOMParser().parseFromString(texto, 'text/html');
                mensaje = (doc.querySelector('.aviso p') || {}).textContent || '';
                const titulo = (doc.querySelector('.aviso h1') || {}).textContent || '';
                if (titulo && mensaje) mensaje = titulo + ': ' + mensaje;

                // El detalle tecnico (SQL, vendor, extension) va en .detalle.
                // En el toast se muestra recortado; completo en la consola.
                const detalle = (doc.querySelector('.aviso .detalle') || {}).textContent || '';
                if (detalle) {
                    console.error('Detalle de la exportación:', detalle);
                    if (respuesta.status >= 500) {
                        const detalleCorto = detalle.length > 300 ? detalle.slice(0, 300) + '…' : detalle;
                        mensaje = mensaje ? mensaje + ' — ' + detalleCorto : detalleCorto;
                    }
                }
            }

            if (respuesta.status === 401) {
                mensaje = mensaje || 'Su sesión expiró. Vuelva a iniciar sesión.';
            }
            showError(mensaje || ('No se pudo generar el archivo (error ' + respuesta.status + ').'));
            return;
        }

        const blob = await respuesta.blob();
        const nombre = opciones.nombre || nombreDesdeCabecera(respuesta) || 'reporte';
        const esPdf = tipo.includes('application/pdf');
        const objeto = URL.createObjectURL(blob);

        if (esPdf) {
            // El PDF se abre en el visor del navegador: no requiere un lector instalado.
            const ventana = window.open(objeto, '_blank');
            if (!ventana) {
                // Con el emergente bloqueado, al menos se ofrece la descarga.
                dispararDescarga(objeto, nombre);
                showInfo('El PDF se descargó porque el navegador bloqueó la ventana emergente.');
            }
        } else {
            dispararDescarga(objeto, nombre);
        }

        // Se libera algo despues para no cortar la apertura del visor.
        setTimeout(() => URL.revokeObjectURL(objeto), 60000);

    } catch (error) {
        showError(error.message || 'No se pudo generar el archivo. Revise su conexión e intente nuevamente.');
    } finally {
        if (boton) {
            boton.disabled = false;
            if (etiquetaOriginal !== null) boton.innerHTML = etiquetaOriginal;
        }
    }
}

/** Nombre sugerido por el servidor en Content-Disposition. */
function nombreDesdeCabecera(respuesta) {
    const cd = respuesta.headers.get('Content-Disposition') || '';
    const match = cd.match(/filename="?([^";]+)"?/i);
    return match ? match[1] : '';
}

function dispararDescarga(objectUrl, nombre) {
    const enlace = document.createElement('a');
    enlace.href = objectUrl;
    enlace.download = nombre;
    document.body.appendChild(enlace);
    enlace.click();
    document.body.removeChild(enlace);
}
