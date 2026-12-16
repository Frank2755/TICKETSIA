(function () {
  'use strict';

  // 1. Sidebar móvil
  const sidebar = document.getElementById('app-sidebar');
  const btnOpenSide = document.getElementById('btn-toggle-sidebar');
  const btnCloseSide = document.getElementById('btn-close-sidebar');
  if (sidebar && btnOpenSide) {
    btnOpenSide.addEventListener('click', () => sidebar.classList.add('is-open'));
  }
  if (sidebar && btnCloseSide) {
    btnCloseSide.addEventListener('click', () => sidebar.classList.remove('is-open'));
  }

  // 2. Toast helper
  const toastEl = document.getElementById('tcs-toast');
  const toastText = document.getElementById('tcs-toast-text');
  let toastTimer = null;

  function showToast(msg) {
    if (!toastEl || !toastText) return;
    toastText.textContent = msg;
    toastEl.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => toastEl.classList.remove('show'), 5000);
  }

  if (toastEl && toastEl.classList.contains('show')) {
    toastTimer = setTimeout(() => toastEl.classList.remove('show'), 5000);
  }

  // 3. Toggle de destacado (estrella) vía fetch
  document.querySelectorAll('.js-star-btn').forEach((btn) => {
    btn.addEventListener('click', async (e) => {
      e.stopPropagation();
      const id = btn.dataset.id;
      const csrf = btn.dataset.csrf;
      if (!id || !csrf) return;

      const body = new URLSearchParams({
        accion: 'toggle_destacado',
        id: id,
        csrf_token: csrf,
      });

      try {
        const res = await fetch('php/acciones_ticket.php', {
          method: 'POST',
          headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'Content-Type': 'application/x-www-form-urlencoded',
          },
          body: body.toString(),
        });
        const data = await res.json();
        if (data && data.ok) {
          const on = Number(data.destacado) === 1;
          btn.classList.toggle('is-on', on);
          const icon = btn.querySelector('i');
          if (icon) {
            icon.classList.toggle('bi-star-fill', on);
            icon.classList.toggle('bi-star', !on);
          }
          const sideCount = document.getElementById('sidebar-count-destacados');
          if (sideCount && typeof data.total_destacados !== 'undefined') {
            sideCount.textContent = String(data.total_destacados);
          }
          showToast(on ? `Ticket #${id} destacado.` : `Ticket #${id} quitado de destacados.`);
        }
      } catch (err) {
        console.error(err);
      }
    });
  });

  // 4. Tabla de tickets: selección múltiple y acciones masivas
  const root = document.getElementById('tcs-root');
  if (root) {
    const checkAll = root.querySelector('.tcs-all');
    const rowChecks = Array.from(root.querySelectorAll('.tcs-row-check'));
    const countEl = root.querySelector('.tcs-count');
    const bulkForm = document.getElementById('bulk-action-form');
    const bulkAccion = document.getElementById('bulk-form-accion');
    const bulkEstado = document.getElementById('bulk-form-estado');
    const bulkAsignado = document.getElementById('bulk-form-asignado');
    const bulkIdsWrap = document.getElementById('bulk-form-ids');

    function getSelectedChecks() {
      return rowChecks.filter((c) => c.checked);
    }

    function syncBulkUI() {
      const selected = getSelectedChecks();
      const total = selected.length;
      root.classList.toggle('tcs-has-selection', total > 0);
      if (countEl) {
        countEl.textContent = String(total);
      }
      if (checkAll && rowChecks.length > 0) {
        checkAll.checked = total === rowChecks.length;
        checkAll.indeterminate = total > 0 && total < rowChecks.length;
      }
      rowChecks.forEach((chk) => {
        const tr = chk.closest('tr');
        if (tr) tr.classList.toggle('tcs-selected', chk.checked);
      });
    }

    if (checkAll) {
      checkAll.addEventListener('change', () => {
        rowChecks.forEach((c) => { c.checked = checkAll.checked; });
        syncBulkUI();
      });
    }

    rowChecks.forEach((chk) => {
      chk.addEventListener('click', (e) => e.stopPropagation());
      chk.addEventListener('change', syncBulkUI);
    });

    const btnClear = document.getElementById('btn-bulk-clear');
    if (btnClear) {
      btnClear.addEventListener('click', () => {
        rowChecks.forEach((c) => { c.checked = false; });
        syncBulkUI();
      });
    }

    function submitBulk(accion, { estado = '', asignado = '' } = {}) {
      const selected = getSelectedChecks();
      if (selected.length === 0 || !bulkForm) return;
      bulkAccion.value = accion;
      bulkEstado.value = estado;
      bulkAsignado.value = asignado;
      bulkIdsWrap.innerHTML = '';
      selected.forEach((chk) => {
        const inp = document.createElement('input');
        inp.type = 'hidden';
        inp.name = 'ids[]';
        inp.value = chk.value;
        bulkIdsWrap.appendChild(inp);
      });
      bulkForm.submit();
    }

    const btnAssignMe = root.querySelector('.js-bulk-assign-me');
    if (btnAssignMe) {
      btnAssignMe.addEventListener('click', () => submitBulk('bulk_asignar', { asignado: 'me' }));
    }

    const selAsig = document.getElementById('bulk-asignar-select');
    if (selAsig) {
      selAsig.addEventListener('change', () => {
        if (selAsig.value !== '') {
          submitBulk('bulk_asignar', { asignado: selAsig.value });
        }
      });
    }

    const selEst = document.getElementById('bulk-estado-select');
    if (selEst) {
      selEst.addEventListener('change', () => {
        if (selEst.value !== '') {
          submitBulk('bulk_estado', { estado: selEst.value });
        }
      });
    }

    const btnBulkDel = document.getElementById('btn-bulk-delete');
    if (btnBulkDel) {
      btnBulkDel.addEventListener('click', () => {
        const total = getSelectedChecks().length;
        if (total === 0) return;
        if (window.confirm(`¿Eliminar permanentemente ${total} ticket(s) seleccionado(s)?`)) {
          submitBulk('bulk_eliminar');
        }
      });
    }

    // Exportar CSV o JSON real de los tickets seleccionados
    root.querySelectorAll('[data-tcs-export]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const format = btn.dataset.tcsExport;
        const selected = getSelectedChecks();
        if (selected.length === 0) return;

        const rows = selected.map((chk) => {
          const tr = chk.closest('tr');
          return {
            id: tr.dataset.id,
            solicitante: tr.dataset.nombre,
            correo: tr.dataset.correo,
            asunto: tr.dataset.asunto,
            descripcion: tr.dataset.descripcion,
            categoria: tr.dataset.categoria,
            prioridad: tr.dataset.prioridad,
            asignado: tr.dataset.asignado,
            estado: tr.dataset.estado,
            fecha: tr.dataset.fecha,
          };
        });

        let content = '';
        let mime = 'text/plain;charset=utf-8';
        let ext = 'txt';

        if (format === 'JSON') {
          content = JSON.stringify(rows, null, 2);
          mime = 'application/json;charset=utf-8';
          ext = 'json';
        } else {
          const headers = ['ID', 'Solicitante', 'Correo', 'Asunto', 'Descripcion', 'Categoria', 'Prioridad', 'Asignado', 'Estado', 'Fecha'];
          const esc = (v) => `"${String(v ?? '').replace(/"/g, '""')}"`;
          const lines = [headers.join(',')];
          rows.forEach((r) => {
            lines.push([r.id, r.solicitante, r.correo, r.asunto, r.descripcion, r.categoria, r.prioridad, r.asignado, r.estado, r.fecha].map(esc).join(','));
          });
          content = '\uFEFF' + lines.join('\r\n');
          mime = 'text/csv;charset=utf-8';
          ext = 'csv';
        }

        const blob = new Blob([content], { type: mime });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `tickets_${new Date().toISOString().slice(0, 10)}.${ext}`;
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(url);
        showToast(`Exportados ${rows.length} ticket(s) en ${format}.`);
      });
    });

    // Click en fila abre el ticket
    root.querySelectorAll('.tcs-row').forEach((tr) => {
      tr.addEventListener('click', (e) => {
        if (e.target.closest('a, button, input, select, label')) return;
        const href = tr.dataset.href;
        if (href) window.location.href = href;
      });
    });

    syncBulkUI();
  }

  // 5. Vista de atención de ticket (ticket.php): tabs de respuesta / nota interna + macros + copiar enlace
  const composerTabs = document.querySelectorAll('[data-composer-mode]');
  const tipoInput = document.getElementById('tipo_respuesta');
  const composerTextarea = document.getElementById('composer-textarea');
  const composerSubmit = document.getElementById('composer-submit');
  const composerForm = document.getElementById('composer-form');

  if (composerTabs.length && tipoInput && composerTextarea && composerSubmit) {
    composerTabs.forEach((tab) => {
      tab.addEventListener('click', () => {
        const mode = tab.dataset.composerMode;
        composerTabs.forEach((t) => t.classList.toggle('is-active', t === tab));
        tipoInput.value = mode;
        const esNota = mode === 'nota';
        composerForm.classList.toggle('is-note-mode', esNota);
        composerTextarea.placeholder = esNota
          ? 'Escribe una nota interna (el cliente invitado NO podrá verla)…'
          : 'Escribe tu respuesta para el cliente invitado…';
        composerSubmit.innerHTML = esNota
          ? '<i class="bi bi-sticky"></i> Guardar nota interna'
          : '<i class="bi bi-send"></i> Enviar respuesta';
      });
    });
  }

  const macroSelect = document.getElementById('macro-select');
  if (macroSelect && composerTextarea) {
    macroSelect.addEventListener('change', () => {
      if (macroSelect.value) {
        composerTextarea.value = composerTextarea.value
          ? composerTextarea.value + '\n\n' + macroSelect.value
          : macroSelect.value;
        macroSelect.value = '';
        composerTextarea.focus();
      }
    });
  }

  const btnCopyTracking = document.getElementById('btn-copy-tracking');
  const trackingInput = document.getElementById('tracking-url');
  if (btnCopyTracking && trackingInput) {
    btnCopyTracking.addEventListener('click', async () => {
      try {
        await navigator.clipboard.writeText(trackingInput.value);
        btnCopyTracking.innerHTML = '<i class="bi bi-check2"></i>';
        setTimeout(() => { btnCopyTracking.innerHTML = '<i class="bi bi-clipboard"></i>'; }, 1800);
      } catch (_) {
        trackingInput.select();
        document.execCommand('copy');
      }
    });
  }
})();
