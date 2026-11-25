/**
 * STUDY MATCH • Utilidades comunes del panel de administración
 *
 * Reúne lo que antes estaba copiado en cada vista del admin:
 *  - Modo claro / oscuro: aplicarTema() y toggleTemaModo() (el botón de la barra
 *    superior lo llama con onclick="toggleTemaModo()").
 *  - Avisos rápidos: mostrarToast(mensaje) sobre el .toast de la vista.
 *
 * Una vista que dibuje algo que depende del tema (por ejemplo los gráficos del
 * resumen) puede definir window.alCambiarTema = function (tema) { ... }.
 * El menú lateral lo maneja sidebar.js.
 */
(function () {
  'use strict';

  var CLAVE_TEMA = 'study-match-theme';
  var DEMORA_TOAST = 3500;

  function temaGuardado() {
    try {
      return localStorage.getItem(CLAVE_TEMA) || 'light';
    } catch (e) {
      return 'light';
    }
  }

  function aplicarTema(tema) {
    document.documentElement.setAttribute('data-bs-theme', tema);
    try { localStorage.setItem(CLAVE_TEMA, tema); } catch (e) { /* almacenamiento no disponible */ }

    var icono = document.getElementById('themeIcon');
    if (icono) {
      icono.className = tema === 'dark' ? 'bi bi-sun-fill text-warning' : 'bi bi-moon-stars text-secondary';
    }

    if (typeof window.alCambiarTema === 'function') window.alCambiarTema(tema);
  }

  // Aviso rápido: usa el .toast de la vista; el texto va en el elemento con data-toast-mensaje
  function mostrarToast(mensaje) {
    var toastEl = document.querySelector('.toast-container .toast');
    if (!toastEl) return;

    var texto = toastEl.querySelector('[data-toast-mensaje]');
    if (!texto) return;

    texto.textContent = mensaje;
    bootstrap.Toast.getOrCreateInstance(toastEl, { delay: DEMORA_TOAST }).show();
  }

  function toggleTemaModo() {
    var actual = document.documentElement.getAttribute('data-bs-theme') || 'light';
    var nuevo = actual === 'dark' ? 'light' : 'dark';
    aplicarTema(nuevo);
    mostrarToast('Modo ' + (nuevo === 'dark' ? 'oscuro' : 'claro') + ' activado');
  }

  // Las vistas llaman a estas funciones desde atributos onclick y desde su propio script
  window.aplicarTema = aplicarTema;
  window.toggleTemaModo = toggleTemaModo;
  window.mostrarToast = mostrarToast;

  document.addEventListener('DOMContentLoaded', function () {
    aplicarTema(temaGuardado());
  });
})();
