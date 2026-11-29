// ============================================================
// ADMIN SUITE – Moderación de Reseñas, Exportar CSV, Quizzes,
// CRM, Reportes, Roles/Bitácora y Respaldos Automáticos
// ============================================================
(function (global) {
  'use strict';

  const ROLE_PERMISSIONS = {
    admin:      ['dashboard', 'banner', 'courses', 'topics', 'videos', 'quizzes', 'users', 'crm', 'reviews', 'subscriptions', 'certificates', 'reports', 'analytics', 'affiliates', 'audit', 'backups'],
    instructor: ['dashboard', 'courses', 'topics', 'videos', 'quizzes', 'reviews', 'certificates', 'reports'],
    soporte:    ['dashboard', 'users', 'crm', 'reviews', 'subscriptions', 'reports', 'audit'],
  };

  let overviewCache = {
    users: [],
    payments: [],
    subscriptions: [],
    reviews: [],
    crm: [],
    quizzes: [],
    audit: [],
    backups: [],
    backupConfig: { enabled: true, intervalHours: 24, lastAutoAt: null },
  };

  function currentUser() {
    try {
      return JSON.parse(global.localStorage.getItem('edu_user') || 'null') || { name: 'Administrador', role: 'admin', email: '' };
    } catch (e) {
      return { name: 'Administrador', role: 'admin', email: '' };
    }
  }

  function esc(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  async function adminApi(action, payload, queryParams) {
    if (!global.AuthAPI) throw new Error('AuthAPI no disponible');
    return global.AuthAPI.apiRequest('api/admin_tools.php', action, payload, queryParams);
  }

  async function loadOverview(silent = false) {
    try {
      const res = await adminApi('overview');
      if (res && res.ok) {
        overviewCache = {
          users: res.users || [],
          payments: res.payments || [],
          subscriptions: res.subscriptions || [],
          reviews: res.reviews || [],
          crm: res.crm || [],
          quizzes: res.quizzes || [],
          audit: res.audit || [],
          backups: res.backups || [],
          backupConfig: res.backupConfig || { enabled: true, intervalHours: 24, lastAutoAt: null },
        };
        try {
          global.localStorage.setItem('edupro_quizzes', JSON.stringify(overviewCache.quizzes));
        } catch (e) {}
      }
    } catch (e) {
      if (!silent) global.toast && global.toast('Modo local: no se pudo consultar el servidor PHP', 'info');
    }
    return overviewCache;
  }

  async function logAudit(actionName, entity, detail) {
    const u = currentUser();
    try {
      const res = await adminApi('audit_add', {
        actor: u.name || 'Administrador',
        role: u.role || 'admin',
        action: actionName,
        entity,
        detail,
      });
      if (res && res.ok && Array.isArray(res.audit)) {
        overviewCache.audit = res.audit;
      }
    } catch (e) {
      const local = JSON.parse(global.localStorage.getItem('edupro_audit_fallback') || '[]');
      local.unshift({
        id: Date.now(),
        actor: u.name || 'Administrador',
        role: u.role || 'admin',
        action: actionName,
        entity,
        detail,
        createdAt: new Date().toISOString(),
      });
      global.localStorage.setItem('edupro_audit_fallback', JSON.stringify(local.slice(0, 200)));
    }
  }

  let bannerCache = null;

  async function renderBannerPage() {
        try {
          const res = await adminApi('banner_get');
          if (res && res.ok) bannerCache = res.banner;
        } catch (error) {
          console.error('No se pudo cargar la configuración del banner.', error);
        }

        const config = bannerCache || {
          enabled: true,
          slides: [
            { image: '../assets/img/course-1.webp', title: '', link: '#cursos' },
            { image: '../assets/img/course-3.webp', title: '', link: '#cursos' },
          ],
        };
        document.getElementById('banner-enabled').checked = config.enabled !== false;

        const container = document.getElementById('banner-slides-admin');
        if (!container) return;
        container.innerHTML = (config.slides || []).map((slide, index) => `
          <article class="banner-slide-admin" data-banner-index="${index}">
            <div class="banner-slide-preview" style="background-image:url('${esc(slide.image)}')"></div>
            <div class="banner-slide-fields">
              <label>Imagen
                <input type="text" class="search-input banner-image" value="${esc(slide.image)}" placeholder="assets/img/curso.webp"/>
              </label>
              <label>Título opcional
                <input type="text" class="search-input banner-title" value="${esc(slide.title || '')}" maxlength="80"/>
              </label>
              <label>Enlace
                <input type="text" class="search-input banner-link" value="${esc(slide.link || '#cursos')}"/>
              </label>
              <label class="btn-admin btn-ghost banner-upload-label">
                <i class="fas fa-upload"></i> Subir imagen
                <input type="file" class="banner-upload" accept="image/jpeg,image/png,image/webp" hidden/>
              </label>
              <button type="button" class="btn-admin btn-danger banner-remove"><i class="fas fa-trash"></i> Eliminar</button>
            </div>
          </article>
        `).join('');

        container.querySelectorAll('.banner-remove').forEach((button) => {
          button.addEventListener('click', () => button.closest('.banner-slide-admin').remove());
        });
        container.querySelectorAll('.banner-upload').forEach((input) => {
          input.addEventListener('change', async () => {
            const file = input.files && input.files[0];
            if (!file) return;
            if (file.size > 4 * 1024 * 1024) {
              global.toast && global.toast('La imagen supera el máximo de 4 MB', 'error');
              return;
            }
            const reader = new FileReader();
            reader.onload = async () => {
              try {
                const res = await adminApi('banner_upload', { data: reader.result });
                if (res && res.ok) {
                  const card = input.closest('.banner-slide-admin');
                  card.querySelector('.banner-image').value = res.image;
                  card.querySelector('.banner-slide-preview').style.backgroundImage = `url('${res.image}')`;
                  global.toast && global.toast('Imagen subida correctamente');
                } else {
                  global.toast && global.toast(res?.error || 'No se pudo subir la imagen', 'error');
                }
              } catch (e) {
                global.toast && global.toast('Error al subir la imagen', 'error');
              }
            };
            reader.readAsDataURL(file);
          });
        });
      }

  async function saveBanner() {
        const container = document.getElementById('banner-slides-admin');
        const slides = container ? [...container.querySelectorAll('.banner-slide-admin')].map((card) => ({
          image: card.querySelector('.banner-image').value.trim(),
          title: card.querySelector('.banner-title').value.trim(),
          link: card.querySelector('.banner-link').value.trim() || '#cursos',
        })).filter((slide) => slide.image) : [];
        const actor = currentUser();
        try {
          const res = await adminApi('banner_save', {
            enabled: document.getElementById('banner-enabled').checked,
            slides,
            actor: actor.name,
            actorRole: actor.role,
          });
          if (res && res.ok) {
            bannerCache = res.banner;
            global.toast && global.toast('Banner de inicio guardado');
            renderBannerPage();
          } else {
            global.toast && global.toast(res?.error || 'No se pudo guardar el banner', 'error');
          }
        } catch (e) {
          global.toast && global.toast('Error guardando el banner', 'error');
        }
  }

  // ── Exportar CSV ─────────────────────────────────────────
  function downloadCSV(filename, headers, rows) {
    const escapeCell = (v) => {
      const s = String(v == null ? '' : v).replace(/\r?\n/g, ' ');
      return /[",;]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s;
    };
    const csv = '\uFEFF' + [headers.map(escapeCell).join(','), ...rows.map((r) => r.map(escapeCell).join(','))].join('\r\n');
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    URL.revokeObjectURL(url);
    global.toast && global.toast(`Archivo ${filename} exportado`);
  }

  function mergedUsersList() {
    const localUsers = global.DB ? global.DB.get('users') : [];
    const byEmail = new Map();
    [...overviewCache.users, ...localUsers].forEach((u) => {
      const key = String(u.email || '').toLowerCase();
      if (!key) return;
      const prev = byEmail.get(key) || {};
      byEmail.set(key, { ...prev, ...u });
    });
    return [...byEmail.values()];
  }

  function exportStudentsCSV() {
    const crmByEmail = new Map((overviewCache.crm || []).map((c) => [String(c.email || '').toLowerCase(), c]));
    const users = mergedUsersList();
    const headers = ['ID', 'Nombre', 'Correo', 'Rol', 'Estado', 'Fecha Registro', 'Etapa CRM', 'Etiquetas', 'Notas'];
    const rows = users.map((u) => {
      const crm = crmByEmail.get(String(u.email || '').toLowerCase()) || {};
      return [
        u.id || '',
        u.name || '',
        u.email || '',
        u.role || 'estudiante',
        u.status || 'activo',
        u.registered || '',
        crm.stage || 'nuevo',
        (crm.tags || []).join(' | '),
        crm.notes || '',
      ];
    });
    downloadCSV(`alumnos_edupro_${new Date().toISOString().slice(0, 10)}.csv`, headers, rows);
    logAudit('Exportar CSV', 'Usuarios', `Exportados ${rows.length} alumnos/usuarios`);
  }

  function exportSalesCSV() {
    const payments = overviewCache.payments || [];
    const localPurchases = global.DB ? global.DB.get('purchases') : [];
    const subs = overviewCache.subscriptions || [];
    const merged = [...payments];
    localPurchases.forEach((lp) => {
      if (!merged.some((p) => p.folio && p.folio === lp.folio)) merged.push(lp);
    });

    const headers = ['Folio', 'Tipo', 'Producto/Plan', 'Comprador', 'Correo', 'Monto MXN', 'Cupon', 'Metodo', 'Estado', 'Fecha'];
    const rows = merged.map((p) => [
      p.folio || '',
      p.itemType || '',
      p.itemTitle || '',
      p.buyerName || '',
      p.buyerEmail || '',
      p.amount || 0,
      p.couponCode || '',
      p.method || '',
      p.status || 'pagado',
      p.createdAt || '',
    ]);

    if (!rows.length && subs.length) {
      subs.forEach((s) => rows.push([s.folio || s.id, s.itemType || 'subscription', s.itemTitle || '', s.buyerName || '', s.email || '', '', '', '', s.status || 'activa', s.start || '']));
    }

    downloadCSV(`ventas_edupro_${new Date().toISOString().slice(0, 10)}.csv`, headers, rows);
    logAudit('Exportar CSV', 'Ventas', `Exportadas ${rows.length} ventas`);
  }

  // ── 1. Moderación de Reseñas ─────────────────────────────
  async function renderReviewsPage() {
    const tbody = document.getElementById('reviews-tbody');
    if (!tbody) return;
    tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:24px;color:var(--text-muted)">Cargando reseñas…</td></tr>';

    let reviews = [];
    try {
      const res = await global.AuthAPI.apiRequest('api/reviews.php', 'admin_list');
      if (res && res.ok) reviews = res.reviews || [];
    } catch (e) {
      reviews = overviewCache.reviews || [];
    }

    const filter = document.getElementById('reviews-filter-status')?.value || '';
    const filtered = filter ? reviews.filter((r) => (r.status || 'pendiente') === filter) : reviews;

    if (!filtered.length) {
      tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:28px;color:var(--text-muted)">No hay reseñas en este filtro.</td></tr>';
      return;
    }

    tbody.innerHTML = filtered.map((r) => {
      const st = r.status || 'pendiente';
      const stars = '★'.repeat(Number(r.rating) || 5) + '☆'.repeat(Math.max(0, 5 - (Number(r.rating) || 5)));
      return `
        <tr>
          <td><strong>${esc(r.name)}</strong><br><small style="color:var(--text-muted)">${esc(r.email || '—')}</small></td>
          <td style="font-size:.82rem">${esc(r.course || 'Plataforma EduPro')}</td>
          <td><span class="stars-inline">${stars}</span></td>
          <td style="max-width:300px;font-size:.83rem">${esc(r.comment)}</td>
          <td><span class="badge-status ${st}">${esc(st)}</span></td>
          <td>
            <div class="actions">
              <button class="btn-icon edit" data-rev-mod="${r.id}" data-rev-status="aprobada" title="Aprobar"><i class="fas fa-check"></i></button>
              <button class="btn-icon" style="background:#dbeafe;color:#1d4ed8" data-rev-mod="${r.id}" data-rev-status="rechazada" title="Rechazar"><i class="fas fa-ban"></i></button>
              <button class="btn-icon delete" data-rev-del="${r.id}" title="Eliminar"><i class="fas fa-trash"></i></button>
            </div>
          </td>
        </tr>
      `;
    }).join('');

    tbody.querySelectorAll('[data-rev-mod]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const id = Number(btn.getAttribute('data-rev-mod'));
        const status = btn.getAttribute('data-rev-status');
        try {
          const res = await global.AuthAPI.apiRequest('api/reviews.php', 'moderate', { id, status });
          if (res && res.ok) {
            global.toast && global.toast(`Reseña marcada como ${status}`);
            await logAudit('Moderar reseña', 'Reseñas', `Reseña #${id} -> ${status}`);
            renderReviewsPage();
          }
        } catch (e) {
          global.toast && global.toast('Error al moderar reseña', 'error');
        }
      });
    });

    tbody.querySelectorAll('[data-rev-del]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const id = Number(btn.getAttribute('data-rev-del'));
        try {
          const res = await global.AuthAPI.apiRequest('api/reviews.php', 'delete', { id });
          if (res && res.ok) {
            global.toast && global.toast('Reseña eliminada');
            await logAudit('Eliminar reseña', 'Reseñas', `Reseña #${id}`);
            renderReviewsPage();
          }
        } catch (e) {
          global.toast && global.toast('Error al eliminar reseña', 'error');
        }
      });
    });
  }

  // ── 2. Constructor de Quizzes ────────────────────────────
  function populateQuizCourseSelects() {
    const courses = global.DB ? global.DB.get('courses') : [];
    const opts = courses.map((c) => `<option value="${c.id}">${esc(c.name)}</option>`).join('');
    const filterEl = document.getElementById('quiz-course-filter');
    const modalEl = document.getElementById('qz-course');
    if (filterEl) {
      const prev = filterEl.value;
      filterEl.innerHTML = '<option value="">Todos los cursos</option>' + opts;
      if (prev) filterEl.value = prev;
    }
    if (modalEl) {
      const prev = modalEl.value;
      modalEl.innerHTML = '<option value="">Selecciona curso…</option>' + opts;
      if (prev) modalEl.value = prev;
    }
  }

  async function renderQuizzesPage() {
    populateQuizCourseSelects();
    await loadOverview(true);
    const filterCourse = document.getElementById('quiz-course-filter')?.value || '';
    const filterType = document.getElementById('quiz-type-filter')?.value || '';
    const courses = global.DB ? global.DB.get('courses') : [];
    let list = overviewCache.quizzes || [];
    if (filterCourse) list = list.filter((q) => String(q.courseId) === String(filterCourse));
    if (filterType) list = list.filter((q) => q.quizType === filterType);

    const tbody = document.getElementById('quizzes-tbody');
    if (!tbody) return;
    tbody.innerHTML = list.map((q) => {
      const course = courses.find((c) => Number(c.id) === Number(q.courseId));
      const correctText = (q.options || [])[q.answer] || '—';
      return `
        <tr>
          <td style="font-size:.82rem">${esc(course ? course.name : 'Curso #' + q.courseId)}</td>
          <td><span class="tag-pill">${q.quizType === 'exam' ? 'Examen final' : 'Ejercicio'}</span></td>
          <td style="max-width:300px"><strong>${esc(q.q)}</strong><br><small style="color:var(--text-muted)">Correcta: ${esc(correctText)}</small></td>
          <td>${(q.options || []).length} opciones</td>
          <td>
            <div class="actions">
              <button class="btn-icon edit" data-qz-edit="${q.id}" title="Editar"><i class="fas fa-pen"></i></button>
              <button class="btn-icon delete" data-qz-del="${q.id}" title="Eliminar"><i class="fas fa-trash"></i></button>
            </div>
          </td>
        </tr>
      `;
    }).join('') || '<tr><td colspan="5" style="text-align:center;padding:28px;color:var(--text-muted)">Aún no has creado preguntas personalizadas. Usa "+ Nueva Pregunta" para añadir ejercicios o reactivos de examen a cualquier curso.</td></tr>';

    tbody.querySelectorAll('[data-qz-edit]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const id = Number(btn.getAttribute('data-qz-edit'));
        const q = (overviewCache.quizzes || []).find((x) => Number(x.id) === id);
        if (!q) return;
        populateQuizCourseSelects();
        document.getElementById('modal-quiz-title').textContent = 'Editar Pregunta';
        document.getElementById('qz-id').value = q.id;
        document.getElementById('qz-course').value = q.courseId;
        document.getElementById('qz-type').value = q.quizType || 'exercise';
        document.getElementById('qz-question').value = q.q || '';
        document.getElementById('qz-opt-0').value = q.options?.[0] || '';
        document.getElementById('qz-opt-1').value = q.options?.[1] || '';
        document.getElementById('qz-opt-2').value = q.options?.[2] || '';
        document.getElementById('qz-opt-3').value = q.options?.[3] || '';
        document.getElementById('qz-answer').value = String(q.answer ?? 0);
        document.getElementById('qz-explanation').value = q.explanation || '';
        global.openModal('modal-quiz');
      });
    });

    tbody.querySelectorAll('[data-qz-del]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const id = Number(btn.getAttribute('data-qz-del'));
        const u = currentUser();
        try {
          const res = await adminApi('quiz_delete', { id, actor: u.name, actorRole: u.role });
          if (res && res.ok) {
            overviewCache.quizzes = res.quizzes || [];
            global.localStorage.setItem('edupro_quizzes', JSON.stringify(overviewCache.quizzes));
            global.toast && global.toast('Pregunta eliminada');
            renderQuizzesPage();
          }
        } catch (e) {
          global.toast && global.toast('Error al eliminar pregunta', 'error');
        }
      });
    });
  }

  // ── 3. CRM Básico ────────────────────────────────────────
  async function renderCrmPage() {
    await loadOverview(true);
    const users = mergedUsersList().filter((u) => !u.role || u.role === 'estudiante' || overviewCache.crm.some((c) => c.email === u.email));
    const crmByEmail = new Map((overviewCache.crm || []).map((c) => [String(c.email || '').toLowerCase(), c]));

    const q = (document.getElementById('crm-search')?.value || '').toLowerCase();
    const stageFilter = document.getElementById('crm-stage-filter')?.value || '';

    const rows = users.map((u) => {
      const email = String(u.email || '').toLowerCase();
      const crm = crmByEmail.get(email) || { stage: 'nuevo', tags: [], notes: '', nextFollowUp: '' };
      return {
        name: u.name || email,
        email: u.email,
        stage: crm.stage || 'nuevo',
        tags: crm.tags || [],
        notes: crm.notes || '',
        nextFollowUp: crm.nextFollowUp || '',
      };
    }).filter((r) => {
      const matchQ = !q || r.name.toLowerCase().includes(q) || r.email.toLowerCase().includes(q) || r.tags.join(' ').toLowerCase().includes(q);
      const matchStage = !stageFilter || r.stage === stageFilter;
      return matchQ && matchStage;
    });

    const stageLabels = { nuevo: 'Nuevo', contactado: 'Contactado', en_riesgo: 'En riesgo', vip: 'VIP activo' };
    const tbody = document.getElementById('crm-tbody');
    if (!tbody) return;
    tbody.innerHTML = rows.map((r) => `
      <tr>
        <td><strong>${esc(r.name)}</strong><br><small style="color:var(--text-muted)">${esc(r.email)}</small></td>
        <td><span class="badge-stage ${esc(r.stage)}">${esc(stageLabels[r.stage] || r.stage)}</span></td>
        <td>${r.tags.length ? r.tags.map((t) => `<span class="tag-pill">${esc(t)}</span>`).join('') : '<span style="color:var(--text-muted);font-size:.8rem">Sin etiquetas</span>'}</td>
        <td style="max-width:240px;font-size:.82rem">${esc(r.notes || '—')}</td>
        <td style="font-size:.82rem">${esc(r.nextFollowUp || '—')}</td>
        <td>
          <button class="btn-admin btn-ghost" style="padding:6px 12px;font-size:.78rem" data-crm-edit="${esc(r.email)}" data-crm-name="${esc(r.name)}">
            <i class="fas fa-pen"></i> Gestionar
          </button>
        </td>
      </tr>
    `).join('') || '<tr><td colspan="6" style="text-align:center;padding:28px;color:var(--text-muted)">No se encontraron alumnos.</td></tr>';

    tbody.querySelectorAll('[data-crm-edit]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const email = btn.getAttribute('data-crm-edit');
        const name = btn.getAttribute('data-crm-name');
        const crm = crmByEmail.get(email.toLowerCase()) || {};
        document.getElementById('crm-email').value = email;
        document.getElementById('crm-student-label').textContent = `${name} (${email})`;
        document.getElementById('crm-stage').value = crm.stage || 'nuevo';
        document.getElementById('crm-tags').value = (crm.tags || []).join(', ');
        document.getElementById('crm-followup').value = crm.nextFollowUp || '';
        document.getElementById('crm-notes').value = crm.notes || '';
        global.openModal('modal-crm');
      });
    });
  }

  // ── 4. Reportes: Ingresos, Finalización, Curso más vendido ──
  async function renderReportsPage() {
    await loadOverview(true);
    const courses = global.DB ? global.DB.get('courses') : [];
    const payments = overviewCache.payments || [];
    const localPurchases = global.DB ? global.DB.get('purchases') : [];
    const allPayments = [...payments];
    localPurchases.forEach((lp) => {
      if (!allPayments.some((p) => p.folio && p.folio === lp.folio)) allPayments.push(lp);
    });

    const realRevenue = allPayments.reduce((sum, p) => sum + (Number(p.amount) || 0), 0);
    const estCatalogRevenue = courses.reduce((sum, c) => sum + ((Number(c.sold) || 0) * (Number(c.price) || 0)), 0);

    // Calcular finalización basada en progreso guardado en este navegador si existe
    let progressSum = 0;
    let progressCount = 0;
    for (let i = 0; i < global.localStorage.length; i++) {
      const k = global.localStorage.key(i) || '';
      if (k.startsWith('edupro_progress_')) {
        try {
          const arr = JSON.parse(global.localStorage.getItem(k) || '[]');
          const cid = Number(k.split('_').pop());
          const totalTopics = (global.COURSES_CATALOG?.topics || []).filter((t) => Number(t.courseId) === cid).length || 5;
          progressSum += Math.min(100, Math.round((arr.length / totalTopics) * 100));
          progressCount++;
        } catch (e) {}
      }
    }
    const completionRate = progressCount ? Math.round(progressSum / progressCount) : 68;

    const byCourse = courses.map((c) => {
      const courseSales = allPayments.filter((p) => p.itemType === 'course' && Number(p.itemId) === Number(c.id));
      const realUnits = courseSales.length;
      const realRev = courseSales.reduce((s, p) => s + (Number(p.amount) || 0), 0);
      const totalUnits = (Number(c.sold) || 0) + realUnits;
      return {
        id: c.id,
        name: c.name,
        price: Number(c.price) || 0,
        realUnits,
        realRev,
        totalUnits,
        estRev: (Number(c.sold) || 0) * (Number(c.price) || 0) + realRev,
      };
    }).sort((a, b) => b.totalUnits - a.totalUnits);

    const best = byCourse[0];
    const kpiBox = document.getElementById('reports-kpis');
    if (kpiBox) {
      kpiBox.innerHTML = `
        <div class="suite-kpi">
          <div class="suite-kpi-label">Ingresos Reales (Checkout)</div>
          <div class="suite-kpi-val">$${realRevenue.toLocaleString()} MXN</div>
          <div class="suite-kpi-sub">${allPayments.length} transacciones registradas · Histórico est.: $${estCatalogRevenue.toLocaleString()}</div>
        </div>
        <div class="suite-kpi">
          <div class="suite-kpi-label">Tasa de Finalización</div>
          <div class="suite-kpi-val">${completionRate}%</div>
          <div class="suite-kpi-sub">${progressCount ? `Calculado sobre ${progressCount} inscripciones activas` : 'Promedio general de alumnos'}</div>
        </div>
        <div class="suite-kpi">
          <div class="suite-kpi-label">Curso Más Vendido</div>
          <div class="suite-kpi-val" style="font-size:1.1rem;line-height:1.25">${esc(best ? best.name : '—')}</div>
          <div class="suite-kpi-sub">${best ? `${best.totalUnits} ventas totales` : ''}</div>
        </div>
        <div class="suite-kpi">
          <div class="suite-kpi-label">Ticket Promedio</div>
          <div class="suite-kpi-val">$${allPayments.length ? Math.round(realRevenue / allPayments.length).toLocaleString() : 0} MXN</div>
          <div class="suite-kpi-sub">Suscripciones activas: ${(overviewCache.subscriptions || []).filter((s) => s.status === 'activa').length}</div>
        </div>
      `;
    }

    const tbody = document.getElementById('reports-courses-tbody');
    if (tbody) {
      tbody.innerHTML = byCourse.map((c, idx) => `
        <tr>
          <td><strong>#${idx + 1} ${esc(c.name)}</strong></td>
          <td>$${c.price.toLocaleString()} MXN</td>
          <td>${c.realUnits}</td>
          <td>${c.totalUnits}</td>
          <td>$${c.realRev.toLocaleString()} MXN</td>
          <td>$${c.estRev.toLocaleString()} MXN</td>
        </tr>
      `).join('');
    }
  }

  async function renderAnalyticsPage() {
    const host = document.getElementById('analytics-report');
    if (!host) return;
    host.textContent = 'Cargando analítica…';
    try {
      const report = await global.AuthAPI.apiRequest('api/analytics.php', 'report');
      if (!report || !report.ok) throw new Error(report && report.error ? report.error : 'No se pudo cargar el reporte.');
      const pages = Object.entries(report.topPages || {}).sort((a, b) => b[1] - a[1]);
      const events = Object.entries(report.eventCounts || {}).sort((a, b) => b[1] - a[1]);
      host.innerHTML = `
        <div class="suite-kpi-grid">
          <div class="suite-kpi"><div class="suite-kpi-label">Eventos (30 días)</div><div class="suite-kpi-val">${Number(report.totalEvents) || 0}</div></div>
          <div class="suite-kpi"><div class="suite-kpi-label">Vistas de página</div><div class="suite-kpi-val">${Number(report.pageViews) || 0}</div></div>
          <div class="suite-kpi"><div class="suite-kpi-label">Cursos con eventos</div><div class="suite-kpi-val">${Object.keys(report.courseViews || {}).length}</div></div>
        </div>
        <div class="dash-grid">
          <div class="card"><div class="card-header-admin"><h3>Páginas más vistas</h3></div><div class="card-body-admin"><table class="admin-table"><thead><tr><th>Página</th><th>Vistas</th></tr></thead><tbody>${pages.length ? pages.map(([page, count]) => `<tr><td>${esc(page)}</td><td>${Number(count) || 0}</td></tr>`).join('') : '<tr><td colspan="2">Aún no hay eventos con consentimiento.</td></tr>'}</tbody></table></div></div>
          <div class="card"><div class="card-header-admin"><h3>Eventos</h3></div><div class="card-body-admin"><table class="admin-table"><thead><tr><th>Evento</th><th>Total</th></tr></thead><tbody>${events.length ? events.map(([name, count]) => `<tr><td>${esc(name)}</td><td>${Number(count) || 0}</td></tr>`).join('') : '<tr><td colspan="2">Aún no hay eventos.</td></tr>'}</tbody></table></div></div>
        </div>`;
    } catch (error) {
      host.textContent = error.message || 'No se pudo cargar el reporte de analítica.';
      global.toast && global.toast(host.textContent, 'error');
    }
  }

  async function renderAffiliatesPage() {
    const host = document.getElementById('affiliate-admin-content');
    if (!host) return;
    host.textContent = 'Cargando solicitudes y comisiones…';
    try {
      const data = await global.AuthAPI.apiRequest('api/affiliates.php', 'admin_list');
      if (!data || !data.ok) throw new Error(data && data.error ? data.error : 'No se pudo cargar el programa de afiliados.');
      const affiliates = Array.isArray(data.affiliates) ? data.affiliates : [];
      const commissions = Array.isArray(data.commissions) ? data.commissions : [];
      host.innerHTML = `
        <div class="card"><div class="card-header-admin"><h3>Solicitudes</h3></div><div class="card-body-admin"><div style="overflow-x:auto"><table class="admin-table"><thead><tr><th>Afiliado</th><th>Correo</th><th>Estado</th><th>Código</th><th>Acciones</th></tr></thead><tbody>
          ${affiliates.length ? affiliates.map(item => `<tr><td>${esc(item.name)}</td><td>${esc(item.email)}</td><td>${esc(item.status)}</td><td>${esc(item.code || '—')}</td><td>${item.status === 'pendiente' ? `<button type="button" class="btn-admin btn-primary" data-affiliate-review="${Number(item.id)}" data-status="activo">Aprobar</button> <button type="button" class="btn-admin btn-danger" data-affiliate-review="${Number(item.id)}" data-status="rechazado">Rechazar</button>` : '—'}</td></tr>`).join('') : '<tr><td colspan="5">No hay solicitudes.</td></tr>'}
        </tbody></table></div></div></div>
        <div class="card mt-24"><div class="card-header-admin"><h3>Comisiones</h3></div><div class="card-body-admin"><div style="overflow-x:auto"><table class="admin-table"><thead><tr><th>Afiliado</th><th>Venta</th><th>Comisión</th><th>Estado</th><th>Fecha</th><th>Acciones</th></tr></thead><tbody>
          ${commissions.length ? commissions.map(item => `<tr><td>${esc(item.affiliateEmail)}</td><td>${esc(item.folio)}</td><td>$${(Number(item.commissionAmount) || 0).toLocaleString('es-MX')} MXN</td><td>${esc(item.status)}</td><td>${esc(item.createdAt)}</td><td>${item.status === 'pendiente' ? `<button type="button" class="btn-admin btn-primary" data-commission-paid="${esc(item.id)}">Marcar pagada</button>` : '—'}</td></tr>`).join('') : '<tr><td colspan="6">No hay comisiones registradas.</td></tr>'}
        </tbody></table></div></div></div>`;
    } catch (error) {
      host.textContent = error.message || 'No se pudo cargar el programa de afiliados.';
      global.toast && global.toast(host.textContent, 'error');
    }
  }

  // ── 5. Roles y Bitácora de Cambios ───────────────────────
  async function renderAuditPage() {
    await loadOverview(true);
    const staffUsers = overviewCache.users || [];
    const staffBody = document.getElementById('roles-users-tbody');
    if (staffBody) {
      staffBody.innerHTML = staffUsers.map((u) => `
        <tr>
          <td><strong>${esc(u.name)}</strong><br><small style="color:var(--text-muted)">${esc(u.email)}</small></td>
          <td>
            <select class="filter-select" data-role-select="${u.id}" data-user-name="${esc(u.name)}" data-user-email="${esc(u.email)}" data-user-status="${esc(u.status || 'activo')}">
              <option value="estudiante" ${u.role === 'estudiante' ? 'selected' : ''}>Estudiante</option>
              <option value="instructor" ${u.role === 'instructor' ? 'selected' : ''}>Instructor</option>
              <option value="soporte" ${u.role === 'soporte' ? 'selected' : ''}>Soporte</option>
              <option value="admin" ${u.role === 'admin' ? 'selected' : ''}>Administrador</option>
            </select>
          </td>
          <td><span class="badge-status ${esc(u.status || 'activo')}">${esc(u.status || 'activo')}</span></td>
          <td>
            <button class="btn-admin btn-primary" style="padding:6px 12px;font-size:.78rem" data-save-role="${u.id}">Guardar rol</button>
          </td>
        </tr>
      `).join('') || '<tr><td colspan="4" style="text-align:center;color:var(--text-muted);padding:20px">No hay cuentas en el servidor.</td></tr>';

      staffBody.querySelectorAll('[data-save-role]').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const id = Number(btn.getAttribute('data-save-role'));
          const sel = staffBody.querySelector(`[data-role-select="${id}"]`);
          if (!sel) return;
          const actor = currentUser();
          if (actor.role !== 'admin') {
            global.toast && global.toast('Solo un Administrador puede cambiar roles', 'error');
            return;
          }
          try {
            const res = await adminApi('user_save', {
              id,
              name: sel.getAttribute('data-user-name'),
              email: sel.getAttribute('data-user-email'),
              role: sel.value,
              status: sel.getAttribute('data-user-status'),
              actor: actor.name,
              actorRole: actor.role,
            });
            if (res && res.ok) {
              global.toast && global.toast('Rol actualizado en la base de datos');
              renderAuditPage();
            }
          } catch (e) {
            global.toast && global.toast('No se pudo actualizar el rol', 'error');
          }
        });
      });
    }

    const logs = overviewCache.audit && overviewCache.audit.length
      ? overviewCache.audit
      : JSON.parse(global.localStorage.getItem('edupro_audit_fallback') || '[]');
    const q = (document.getElementById('audit-search')?.value || '').toLowerCase();
    const filtered = logs.filter((l) =>
      !q ||
      String(l.actor || '').toLowerCase().includes(q) ||
      String(l.action || '').toLowerCase().includes(q) ||
      String(l.entity || '').toLowerCase().includes(q) ||
      String(l.detail || '').toLowerCase().includes(q)
    );

    const tbody = document.getElementById('audit-tbody');
    if (tbody) {
      tbody.innerHTML = filtered.map((l) => `
        <tr>
          <td style="font-size:.78rem;white-space:nowrap">${esc((l.createdAt || '').replace('T', ' ').slice(0, 19))}</td>
          <td><strong>${esc(l.actor)}</strong></td>
          <td><span class="badge-role ${esc(l.role)}">${esc(l.role)}</span></td>
          <td><span class="tag-pill">${esc(l.entity)}</span></td>
          <td>${esc(l.action)}</td>
          <td style="font-size:.82rem;color:var(--text-muted)">${esc(l.detail)}</td>
        </tr>
      `).join('') || '<tr><td colspan="6" style="text-align:center;padding:24px;color:var(--text-muted)">Aún no hay movimientos registrados en la bitácora.</td></tr>';
    }
  }

  // ── 6. Respaldos Automáticos ─────────────────────────────
  async function renderBackupsPage() {
    await loadOverview(true);
    const cfg = overviewCache.backupConfig || { enabled: true, intervalHours: 24, lastAutoAt: null };
    const enabledEl = document.getElementById('backup-auto-enabled');
    const intervalEl = document.getElementById('backup-auto-interval');
    const lastEl = document.getElementById('backup-last-auto');
    if (enabledEl) enabledEl.checked = Boolean(cfg.enabled);
    if (intervalEl) intervalEl.value = String(cfg.intervalHours || 24);
    if (lastEl) lastEl.textContent = cfg.lastAutoAt ? `Último automático: ${cfg.lastAutoAt.replace('T', ' ').slice(0, 19)}` : 'Sin respaldo automático previo';

    const list = overviewCache.backups || [];
    const tbody = document.getElementById('backups-tbody');
    if (!tbody) return;
    tbody.innerHTML = list.map((b) => `
      <tr>
        <td><code>${esc(b.file)}</code></td>
        <td style="font-size:.82rem">${esc((b.createdAt || '').replace('T', ' ').slice(0, 19))}</td>
        <td><span class="tag-pill">${esc(b.trigger)}</span></td>
        <td>${esc(b.actor)}</td>
        <td>${Math.max(1, Math.round((Number(b.sizeBytes) || 0) / 1024))} KB</td>
        <td>
          <div class="actions">
            <a class="btn-icon view" href="../api/admin_tools.php?action=backup_download&file=${encodeURIComponent(b.file)}" title="Descargar JSON"><i class="fas fa-download"></i></a>
            <button class="btn-icon edit" data-restore-backup="${esc(b.file)}" title="Restaurar este respaldo"><i class="fas fa-undo"></i></button>
          </div>
        </td>
      </tr>
    `).join('') || '<tr><td colspan="6" style="text-align:center;padding:28px;color:var(--text-muted)">No hay respaldos guardados aún.</td></tr>';

    tbody.querySelectorAll('[data-restore-backup]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const file = btn.getAttribute('data-restore-backup');
        const actor = currentUser();
        if (actor.role !== 'admin') {
          global.toast && global.toast('Solo un Administrador puede restaurar respaldos', 'error');
          return;
        }
        if (!global.confirm(`¿Restaurar la base de datos desde ${file}? Se creará una copia de seguridad previa automáticamente.`)) return;
        try {
          const res = await adminApi('backup_restore', { file, actor: actor.name, actorRole: actor.role });
          if (res && res.ok) {
            global.toast && global.toast('Base de datos restaurada correctamente');
            renderBackupsPage();
          }
        } catch (e) {
          global.toast && global.toast('Error al restaurar respaldo', 'error');
        }
      });
    });
  }

  // ── Permisos por Rol en Sidebar/Topbar ───────────────────
  function applyRolePermissions() {
    const u = currentUser();
    const role = ROLE_PERMISSIONS[u.role] ? u.role : 'admin';
    const allowed = new Set(ROLE_PERMISSIONS[role]);

    const nameEl = document.getElementById('topbar-user-name');
    const avEl = document.getElementById('topbar-user-avatar');
    if (nameEl) nameEl.textContent = `${u.name || 'Staff'} (${role})`;
    if (avEl && u.name) avEl.textContent = u.name.trim()[0].toUpperCase();

    document.querySelectorAll('.nav-item[data-page]').forEach((item) => {
      const page = item.getAttribute('data-page');
      item.style.display = allowed.has(page) ? '' : 'none';
    });
  }

  // ── Inicialización y Listeners ───────────────────────────
  function init() {
    applyRolePermissions();

    // Disparar respaldo automático silencioso al abrir el panel
    adminApi('backup_auto').then((res) => {
      if (res && res.ok && res.created) {
        global.toast && global.toast(`Respaldo automático creado: ${res.created.file}`, 'info');
      }
    }).catch(() => {});

    loadOverview(true);
    document.getElementById('btn-save-banner')?.addEventListener('click', saveBanner);
    document.getElementById('btn-add-banner-slide')?.addEventListener('click', () => {
      const container = document.getElementById('banner-slides-admin');
      if (!container) return;
      const card = document.createElement('article');
      card.className = 'banner-slide-admin';
      card.innerHTML = `
        <div class="banner-slide-preview" style="background-image:url('../assets/img/course-1.webp')"></div>
        <div class="banner-slide-fields">
          <label>Imagen<input type="text" class="search-input banner-image" value="assets/img/course-1.webp"/></label>
          <label>Título opcional<input type="text" class="search-input banner-title" maxlength="80"/></label>
          <label>Enlace<input type="text" class="search-input banner-link" value="#cursos"/></label>
          <button type="button" class="btn-admin btn-danger banner-remove"><i class="fas fa-trash"></i> Eliminar</button>
        </div>`;
      container.appendChild(card);
      card.querySelector('.banner-remove').addEventListener('click', () => card.remove());
    });

    document.getElementById('btn-export-users-csv')?.addEventListener('click', async () => {
      await loadOverview(true);
      exportStudentsCSV();
    });
    document.getElementById('btn-export-sales-csv')?.addEventListener('click', async () => {
      await loadOverview(true);
      exportSalesCSV();
    });
    document.getElementById('btn-rep-export-users')?.addEventListener('click', async () => {
      await loadOverview(true);
      exportStudentsCSV();
    });
    document.getElementById('btn-rep-export-sales')?.addEventListener('click', async () => {
      await loadOverview(true);
      exportSalesCSV();
    });

    document.getElementById('reviews-filter-status')?.addEventListener('change', renderReviewsPage);
    document.getElementById('btn-refresh-analytics')?.addEventListener('click', renderAnalyticsPage);
    document.getElementById('btn-refresh-affiliates')?.addEventListener('click', renderAffiliatesPage);
    document.addEventListener('click', async (event) => {
      const reviewButton = event.target.closest('[data-affiliate-review]');
      const paidButton = event.target.closest('[data-commission-paid]');
      if (!reviewButton && !paidButton) return;
      const button = reviewButton || paidButton;
      button.disabled = true;
      try {
        const result = reviewButton
          ? await global.AuthAPI.apiRequest('api/affiliates.php', 'admin_moderate', {
            id: Number(reviewButton.dataset.affiliateReview),
            status: reviewButton.dataset.status,
          })
          : await global.AuthAPI.apiRequest('api/affiliates.php', 'admin_mark_paid', {
            id: paidButton.dataset.commissionPaid,
          });
        if (!result || !result.ok) throw new Error(result && result.error ? result.error : 'No se pudo actualizar el programa.');
        await renderAffiliatesPage();
      } catch (error) {
        global.toast && global.toast(error.message || 'No se pudo actualizar el programa.', 'error');
        button.disabled = false;
      }
    });

    document.getElementById('quiz-course-filter')?.addEventListener('change', renderQuizzesPage);
    document.getElementById('quiz-type-filter')?.addEventListener('change', renderQuizzesPage);
    document.getElementById('btn-add-quiz')?.addEventListener('click', () => {
      populateQuizCourseSelects();
      document.getElementById('modal-quiz-title').textContent = 'Nueva Pregunta de Quiz / Examen';
      document.getElementById('form-quiz').reset();
      document.getElementById('qz-id').value = '';
      global.openModal('modal-quiz');
    });

    document.getElementById('form-quiz')?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const actor = currentUser();
      const options = [
        document.getElementById('qz-opt-0').value.trim(),
        document.getElementById('qz-opt-1').value.trim(),
        document.getElementById('qz-opt-2').value.trim(),
        document.getElementById('qz-opt-3').value.trim(),
      ].filter(Boolean);
      const payload = {
        id: Number(document.getElementById('qz-id').value) || 0,
        courseId: Number(document.getElementById('qz-course').value),
        quizType: document.getElementById('qz-type').value,
        q: document.getElementById('qz-question').value.trim(),
        options,
        answer: Number(document.getElementById('qz-answer').value) || 0,
        explanation: document.getElementById('qz-explanation').value.trim(),
        actor: actor.name,
        actorRole: actor.role,
      };
      try {
        const res = await adminApi('quiz_save', payload);
        if (res && res.ok) {
          overviewCache.quizzes = res.quizzes || [];
          global.localStorage.setItem('edupro_quizzes', JSON.stringify(overviewCache.quizzes));
          global.closeModal('modal-quiz');
          global.toast && global.toast('Pregunta guardada correctamente');
          renderQuizzesPage();
        } else {
          global.toast && global.toast(res?.error || 'Revisa los campos del quiz', 'error');
        }
      } catch (err) {
        global.toast && global.toast('Error al guardar la pregunta', 'error');
      }
    });

    document.getElementById('crm-search')?.addEventListener('input', renderCrmPage);
    document.getElementById('crm-stage-filter')?.addEventListener('change', renderCrmPage);
    document.getElementById('form-crm')?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const actor = currentUser();
      const email = document.getElementById('crm-email').value;
      const label = document.getElementById('crm-student-label').textContent;
      const name = label.split('(')[0].trim();
      const tags = document.getElementById('crm-tags').value.split(',').map((t) => t.trim()).filter(Boolean);
      try {
        const res = await adminApi('crm_save', {
          email,
          name,
          stage: document.getElementById('crm-stage').value,
          tags,
          nextFollowUp: document.getElementById('crm-followup').value,
          notes: document.getElementById('crm-notes').value.trim(),
          actor: actor.name,
          actorRole: actor.role,
        });
        if (res && res.ok) {
          overviewCache.crm = res.crm || [];
          global.closeModal('modal-crm');
          global.toast && global.toast('Seguimiento CRM guardado');
          renderCrmPage();
        }
      } catch (err) {
        global.toast && global.toast('Error guardando CRM', 'error');
      }
    });

    document.getElementById('audit-search')?.addEventListener('input', renderAuditPage);

    document.getElementById('btn-create-backup')?.addEventListener('click', async () => {
      const actor = currentUser();
      try {
        const res = await adminApi('backup_create', { actor: actor.name, actorRole: actor.role });
        if (res && res.ok) {
          global.toast && global.toast('Respaldo creado: ' + res.backup.file);
          renderBackupsPage();
        }
      } catch (e) {
        global.toast && global.toast('Error creando respaldo', 'error');
      }
    });

    document.getElementById('btn-save-backup-cfg')?.addEventListener('click', async () => {
      const actor = currentUser();
      const enabled = document.getElementById('backup-auto-enabled').checked;
      const intervalHours = Number(document.getElementById('backup-auto-interval').value) || 24;
      try {
        const res = await adminApi('backup_config_save', {
          enabled,
          intervalHours,
          actor: actor.name,
          actorRole: actor.role,
        });
        if (res && res.ok) {
          global.toast && global.toast('Configuración de respaldo automático guardada');
          renderBackupsPage();
        }
      } catch (e) {
        global.toast && global.toast('Error guardando configuración', 'error');
      }
    });
  }

  global.AdminSuite = {
    init,
    logAudit,
    renderPage(name) {
      const map = {
        banner: renderBannerPage,
        reviews: renderReviewsPage,
        quizzes: renderQuizzesPage,
        crm: renderCrmPage,
        reports: renderReportsPage,
        analytics: renderAnalyticsPage,
        affiliates: renderAffiliatesPage,
        audit: renderAuditPage,
        backups: renderBackupsPage,
      };
      if (map[name]) map[name]();
    },
  };
})(window);
