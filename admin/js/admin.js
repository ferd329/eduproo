// ============================================================
// ADMIN PANEL – main controller
// ============================================================

// ── Auth guard ────────────────────────────────────────────
(function() {
  const u = JSON.parse(localStorage.getItem('edu_user') || 'null');
  if (!u || !['admin', 'instructor', 'soporte'].includes(u.role)) {
    window.location.href = window.AuthAPI ? AuthAPI.appUrl('login.html') : '../login.html';
  }
})();

DB.init();

const $  = id => document.getElementById(id);
const $$ = sel => document.querySelectorAll(sel);

function toast(msg, type = 'success') {
  const wrap = $('toast-container');
  const icons = { success:'fa-check-circle', error:'fa-times-circle', info:'fa-info-circle' };
  const el = document.createElement('div');
  el.className = `toast ${type}`;
  el.innerHTML = `<i class="fas ${icons[type]}"></i><span>${msg}</span>`;
  wrap.appendChild(el);
  setTimeout(() => el.remove(), 3200);
}

function openModal(id)  { $(id).classList.add('open'); }
function closeModal(id) { $(id).classList.remove('open'); }

function getYouTubeId(url) {
  if (!url) return null;
  const m = url.match(/(?:youtu\.be\/|youtube\.com(?:\/embed\/|\/v\/|\/watch\?v=|\/watch\?.+&v=))([\w-]{11})/);
  return m ? m[1] : null;
}
function ytEmbed(url) {
  const id = getYouTubeId(url);
  return id ? `https://www.youtube-nocookie.com/embed/${id}` : null;
}

const avatarColors = ['#2563eb','#0284c7','#1d4ed8','#0369a1','#1e40af','#075985'];
function colorFor(name) {
  let h = 0;
  for (let c of name) h = (h * 31 + c.charCodeAt(0)) & 0xffff;
  return avatarColors[h % avatarColors.length];
}
function safeAvatarColor(color, name) {
  return avatarColors.includes(color) ? color : colorFor(name);
}
function initials(name) {
  return name.split(' ').slice(0,2).map(w => w[0]).join('').toUpperCase();
}

// ── navigation ───────────────────────────────────────────
const pageLabels = {
  dashboard:'Dashboard', banner:'Banner de Inicio', courses:'Cursos', topics:'Temas por Curso',
  videos:'Videos de YouTube', quizzes:'Constructor de Quizzes',
  users:'Usuarios', crm:'CRM de Alumnos', reviews:'Moderación de Reseñas',
  subscriptions:'Suscripciones', certificates:'Certificados',
  reports:'Reportes y CSV', audit:'Roles y Bitácora', backups:'Respaldos BD'
};

function showPage(name) {
  Object.keys(pageLabels).forEach(p => {
    const el = $(`page-${p}`);
    if (el) el.style.display = p === name ? 'block' : 'none';
  });
  $$('.nav-item').forEach(a => a.classList.toggle('active', a.dataset.page === name));
  $('breadcrumb-text').textContent = pageLabels[name] || name;
  renderPage(name);
}

$$('.nav-item[data-page]').forEach(a => {
  a.addEventListener('click', e => {
    e.preventDefault();
    showPage(a.dataset.page);
    if (window.innerWidth <= 768) $('sidebar').classList.remove('open');
  });
});

$('menuToggle').addEventListener('click', () => $('sidebar').classList.toggle('open'));
$('sidebarClose').addEventListener('click', () => $('sidebar').classList.remove('open'));
$('logoutBtn').addEventListener('click', async e => {
  e.preventDefault();
  try {
    if (window.AuthAPI) await AuthAPI.request('logout');
    else await fetch('../api/auth.php?action=logout');
  } catch(err) {}
  localStorage.removeItem('edu_user');
  window.location.href = window.AuthAPI ? AuthAPI.appUrl('login.html') : '../login.html';
});

$$('.modal-overlay').forEach(overlay => {
  overlay.addEventListener('click', e => { if (e.target === overlay) closeModal(overlay.id); });
});
document.addEventListener('click', e => {
  const btn = e.target.closest('[data-modal]');
  if (btn) closeModal(btn.dataset.modal);
});

function renderPage(name) {
  const r = {
    dashboard: renderDashboard, courses: renderCourses,
    topics: renderTopics, videos: renderVideos,
    users: renderUsers, subscriptions: renderSubscriptions,
    certificates: renderCertificates,
  };
  if (r[name]) r[name]();
  else if (window.AdminSuite) window.AdminSuite.renderPage(name);
}

// ============================================================
// DASHBOARD
// ============================================================
function renderDashboard() {
  const courses = DB.get('courses');
  const users   = DB.get('users');
  const subs    = DB.get('subs');
  const certs   = DB.get('certs');

  $('stat-courses').textContent = courses.filter(c => c.status === 'activo').length;
  $('stat-users').textContent   = users.length;
  $('stat-subs').textContent    = subs.filter(s => s.status === 'activa').length;
  $('stat-certs').textContent   = certs.length;

  const sorted = [...courses].sort((a,b) => (b.sold||0) - (a.sold||0)).slice(0,5);
  const max    = sorted[0]?.sold || 1;
  $('bestsellers-list').innerHTML = sorted.map((c,i) => `
    <div class="bestseller-item">
      <div class="bs-rank">${i+1}</div>
      <div class="bs-info">
        <div class="bs-name">${c.name}</div>
        <div class="bs-bar-wrap"><div class="bs-bar" style="width:${Math.round((c.sold||0)/max*100)}%"></div></div>
      </div>
      <span class="bs-count">${c.sold||0} alumnos</span>
    </div>
  `).join('');

  const recentUsers = [...users].reverse().slice(0, 6);
  $('recent-regs').innerHTML = recentUsers.map(u => {
    const sub = subs.find(s => s.userId === u.id);
    const courseName = sub ? (courses.find(c => c.id === sub.courseId)?.name || '—') : '—';
    return `<tr>
      <td><div class="user-cell">
        <div class="user-avatar" style="background:${safeAvatarColor(u.color,u.name)}">${initials(u.name)}</div>
        ${u.name}
      </div></td>
      <td style="font-size:.82rem">${courseName}</td>
      <td style="font-size:.82rem">${u.registered}</td>
    </tr>`;
  }).join('');

  const orgSold  = courses.filter(c => c.cat === 'organica').reduce((a,c) => a+(c.sold||0), 0);
  const inorgSold = courses.filter(c => c.cat === 'inorganica').reduce((a,c) => a+(c.sold||0), 0);
  const labSold  = courses.filter(c => c.name.toLowerCase().includes('lab')).reduce((a,c) => a+(c.sold||0), 0);
  const chartMax = Math.max(orgSold, inorgSold, labSold, 1);
  const bars = [
    { label:'Q. Orgánica',   val:orgSold,   color:'#1d4ed8' },
    { label:'Q. Inorgánica', val:inorgSold, color:'#2563eb' },
    { label:'Laboratorio',   val:labSold,   color:'#3b82f6' },
    { label:'Total',         val:orgSold+inorgSold, color:'#0284c7' },
  ];
  $('bar-chart').innerHTML = bars.map(b => `
    <div class="bar-item">
      <span class="bar-val">${b.val}</span>
      <div class="bar-col" style="height:${Math.round(b.val/chartMax*140)+20}px;background:${b.color}"></div>
      <span class="bar-label">${b.label}</span>
    </div>
  `).join('');
}

// ============================================================
// COURSES
// ============================================================
function populateCourseSelects() {
  const courses = DB.get('courses');
  const opts = courses.map(c => `<option value="${c.id}">${c.name}</option>`).join('');
  const selects = ['t-course','v-course','s-course','cert-course','topics-course-filter','videos-course-filter'];
  selects.forEach(id => {
    const el = $(id);
    if (!el) return;
    const isFilter = id.includes('filter');
    const prev = el.value;
    el.innerHTML = (isFilter ? '<option value="">Todos los cursos</option>' : '<option value="">Selecciona un curso…</option>') + opts;
    if (prev) el.value = prev;
  });
}

function renderCourses() {
  const q   = ($('course-search')?.value || '').toLowerCase();
  const cat = $('course-filter-cat')?.value || '';
  const list = DB.get('courses').filter(c =>
    (!q || c.name.toLowerCase().includes(q)) && (!cat || c.cat === cat)
  );
  $('courses-tbody').innerHTML = list.map(c => `
    <tr>
      <td><strong>${c.name}</strong><br><small style="color:var(--text-muted)">${c.desc.substring(0,60)}…</small></td>
      <td><span class="badge-cat ${c.cat}">${c.cat === 'organica' ? 'Q. Orgánica' : 'Q. Inorgánica'}</span></td>
      <td>${c.hours} hrs</td>
      <td>$${c.price.toLocaleString()} MXN</td>
      <td>${c.students || 0}</td>
      <td><span class="badge-status ${c.status}">${c.status}</span></td>
      <td><div class="actions">
        <button class="btn-icon edit"   onclick="editCourse(${c.id})"   title="Editar"><i class="fas fa-pen"></i></button>
        <button class="btn-icon delete" onclick="deleteCourse(${c.id})" title="Eliminar"><i class="fas fa-trash"></i></button>
      </div></td>
    </tr>
  `).join('') || '<tr><td colspan="7" style="text-align:center;color:var(--text-muted);padding:28px">No hay cursos</td></tr>';
}

$('course-search').addEventListener('input', renderCourses);
$('course-filter-cat').addEventListener('change', renderCourses);

$('btn-add-course').addEventListener('click', () => {
  $('modal-course-title').textContent = 'Agregar Curso';
  $('form-course').reset();
  $('course-id').value = '';
  openModal('modal-course');
});

function editCourse(id) {
  const c = DB.get('courses').find(x => x.id === id);
  if (!c) return;
  $('modal-course-title').textContent = 'Modificar Curso';
  $('course-id').value = c.id;
  $('c-name').value    = c.name;
  $('c-cat').value     = c.cat;
  $('c-desc').value    = c.desc;
  $('c-hours').value   = c.hours;
  $('c-level').value   = c.level;
  $('c-price').value   = c.price;
  $('c-img').value     = c.img  || '';
  $('c-status').value  = c.status;
  openModal('modal-course');
}

function deleteCourse(id) {
  const c = DB.get('courses').find(x => x.id === id);
  $('delete-confirm-text').textContent = `¿Eliminar el curso "${c?.name}"? Esta acción no se puede deshacer.`;
  $('btn-confirm-delete').onclick = () => {
    DB.remove('courses', id);
    closeModal('modal-delete');
    renderCourses();
    renderDashboard();
    toast('Curso eliminado');
  };
  openModal('modal-delete');
}

$('form-course').addEventListener('submit', e => {
  e.preventDefault();
  const id = parseInt($('course-id').value) || null;
  const data = {
    name:  $('c-name').value.trim(),
    cat:   $('c-cat').value,
    desc:  $('c-desc').value.trim(),
    hours: parseInt($('c-hours').value),
    level: $('c-level').value,
    price: parseInt($('c-price').value),
    img:   $('c-img').value.trim(),
    status:$('c-status').value,
  };
  if (id) { DB.update('courses', id, data); toast('Curso actualizado'); window.AdminSuite?.logAudit('Editar curso', 'Cursos', data.name); }
  else    { DB.add('courses', { ...data, students:0, sold:0 }); toast('Curso agregado'); window.AdminSuite?.logAudit('Crear curso', 'Cursos', data.name); }
  closeModal('modal-course');
  renderCourses();
  renderDashboard();
  populateCourseSelects();
});

// ============================================================
// TOPICS
// ============================================================
function renderTopics() {
  populateCourseSelects();
  const filter  = $('topics-course-filter')?.value || '';
  let topics    = DB.get('topics');
  if (filter) topics = topics.filter(t => t.courseId == filter);
  const courses = DB.get('courses');
  $('topics-tbody').innerHTML = topics.map(t => {
    const course = courses.find(c => c.id === t.courseId);
    return `<tr>
      <td>${t.num}</td>
      <td><strong>${t.title}</strong></td>
      <td style="font-size:.82rem">${course?.name || '—'}</td>
      <td>${t.duration || '—'}</td>
      <td style="max-width:220px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:.82rem">${t.desc || '—'}</td>
      <td><div class="actions">
        <button class="btn-icon edit"   onclick="editTopic(${t.id})"   title="Editar"><i class="fas fa-pen"></i></button>
        <button class="btn-icon delete" onclick="deleteTopic(${t.id})" title="Eliminar"><i class="fas fa-trash"></i></button>
      </div></td>
    </tr>`;
  }).join('') || '<tr><td colspan="6" style="text-align:center;color:var(--text-muted);padding:28px">No hay temas registrados</td></tr>';
}

$('topics-course-filter').addEventListener('change', renderTopics);

$('btn-add-topic').addEventListener('click', () => {
  $('modal-topic-title').textContent = 'Agregar Tema';
  $('form-topic').reset();
  $('topic-id').value = '';
  populateCourseSelects();
  openModal('modal-topic');
});

function editTopic(id) {
  const t = DB.get('topics').find(x => x.id === id);
  if (!t) return;
  $('modal-topic-title').textContent = 'Modificar Tema';
  populateCourseSelects();
  $('topic-id').value  = t.id;
  $('t-course').value  = t.courseId;
  $('t-num').value     = t.num;
  $('t-title').value   = t.title;
  $('t-desc').value    = t.desc || '';
  $('t-duration').value= t.duration || '';
  openModal('modal-topic');
}

function deleteTopic(id) {
  const t = DB.get('topics').find(x => x.id === id);
  $('delete-confirm-text').textContent = `¿Eliminar el tema "${t?.title}"?`;
  $('btn-confirm-delete').onclick = () => {
    DB.remove('topics', id);
    closeModal('modal-delete');
    renderTopics();
    toast('Tema eliminado');
  };
  openModal('modal-delete');
}

$('form-topic').addEventListener('submit', e => {
  e.preventDefault();
  const id = parseInt($('topic-id').value) || null;
  const data = {
    courseId: parseInt($('t-course').value),
    num:      parseInt($('t-num').value),
    title:    $('t-title').value.trim(),
    desc:     $('t-desc').value.trim(),
    duration: $('t-duration').value.trim(),
  };
  if (id) { DB.update('topics', id, data); toast('Tema actualizado'); }
  else    { DB.add('topics', data); toast('Tema agregado'); }
  closeModal('modal-topic');
  renderTopics();
});

// ============================================================
// VIDEOS
// ============================================================
function populateVideoTopics(courseId, selectedTopicId) {
  const topics = DB.get('topics').filter(t => !courseId || t.courseId == courseId);
  $('v-topic').innerHTML = '<option value="">Sin tema específico</option>' +
    topics.map(t => `<option value="${t.id}" ${t.id == selectedTopicId ? 'selected' : ''}>${t.num}. ${t.title}</option>`).join('');
}

function updateVideoPreview(url) {
  const embed = ytEmbed(url);
  $('video-preview').innerHTML = embed
    ? `<iframe src="${embed}" allowfullscreen allow="autoplay; encrypted-media"></iframe>`
    : `<div class="preview-placeholder"><i class="fab fa-youtube"></i><span>URL inválida de YouTube</span></div>`;
}

function renderVideos() {
  populateCourseSelects();
  const filter  = $('videos-course-filter')?.value || '';
  let videos    = DB.get('videos');
  const courses = DB.get('courses');
  const topics  = DB.get('topics');
  if (filter) videos = videos.filter(v => v.courseId == filter);
  $('videos-grid').innerHTML = videos.map(v => {
    const course = courses.find(c => c.id === v.courseId);
    const topic  = topics.find(t => t.id === v.topicId);
    const embed  = ytEmbed(v.url);
    return `<div class="video-card">
      <div class="video-thumb">
        ${embed
          ? `<iframe src="${embed}" allow="accelerometer; autoplay; encrypted-media; gyroscope" allowfullscreen></iframe>`
          : `<div style="display:flex;align-items:center;justify-content:center;height:100%;color:rgba(255,255,255,.4);position:absolute;inset:0"><i class="fab fa-youtube" style="font-size:3rem;color:#2563eb"></i></div>`}
      </div>
      <div class="video-info">
        <div class="video-title">${v.title}</div>
        <div class="video-meta">
          <span><i class="fas fa-book-open"></i> ${course?.name || '—'}</span>
          ${topic ? `<span><i class="fas fa-list-ul"></i> Tema ${topic.num}</span>` : ''}
        </div>
      </div>
      <div class="video-actions">
        <button class="btn-icon edit"   onclick="editVideo(${v.id})"   title="Editar"><i class="fas fa-pen"></i></button>
        <button class="btn-icon delete" onclick="deleteVideo(${v.id})" title="Eliminar"><i class="fas fa-trash"></i></button>
        <a class="btn-icon view" href="${v.url}" target="_blank" title="Ver en YouTube"><i class="fab fa-youtube"></i></a>
      </div>
    </div>`;
  }).join('') || '<p style="color:var(--text-muted);padding:20px">No hay videos registrados.</p>';
}

$('videos-course-filter').addEventListener('change', renderVideos);
$('v-url').addEventListener('input', e => updateVideoPreview(e.target.value));
$('v-course').addEventListener('change', e => populateVideoTopics(e.target.value));

$('btn-add-video').addEventListener('click', () => {
  $('modal-video-title').textContent = 'Agregar Video de YouTube';
  $('form-video').reset();
  $('video-id').value = '';
  $('video-preview').innerHTML = `<div class="preview-placeholder"><i class="fab fa-youtube"></i><span>Ingresa una URL para ver la vista previa</span></div>`;
  populateCourseSelects();
  populateVideoTopics();
  openModal('modal-video');
});

function editVideo(id) {
  const v = DB.get('videos').find(x => x.id === id);
  if (!v) return;
  $('modal-video-title').textContent = 'Modificar Video';
  populateCourseSelects();
  $('video-id').value = v.id;
  $('v-course').value = v.courseId;
  $('v-title').value  = v.title;
  $('v-url').value    = v.url;
  populateVideoTopics(v.courseId, v.topicId);
  updateVideoPreview(v.url);
  openModal('modal-video');
}

function deleteVideo(id) {
  const v = DB.get('videos').find(x => x.id === id);
  $('delete-confirm-text').textContent = `¿Eliminar el video "${v?.title}"?`;
  $('btn-confirm-delete').onclick = () => {
    DB.remove('videos', id);
    closeModal('modal-delete');
    renderVideos();
    toast('Video eliminado');
  };
  openModal('modal-delete');
}

$('form-video').addEventListener('submit', e => {
  e.preventDefault();
  const id = parseInt($('video-id').value) || null;
  const data = {
    courseId: parseInt($('v-course').value),
    topicId:  parseInt($('v-topic').value) || null,
    title:    $('v-title').value.trim(),
    url:      $('v-url').value.trim(),
  };
  if (id) { DB.update('videos', id, data); toast('Video actualizado'); }
  else    { DB.add('videos', data); toast('Video agregado'); }
  closeModal('modal-video');
  renderVideos();
});

// ============================================================
// USERS
// ============================================================
function renderUsers() {
  const q    = ($('user-search')?.value || '').toLowerCase();
  const role = $('user-filter-role')?.value || '';
  const list = DB.get('users').filter(u =>
    (!q || u.name.toLowerCase().includes(q) || u.email.toLowerCase().includes(q)) &&
    (!role || u.role === role)
  );
  $('users-tbody').innerHTML = list.map(u => `
    <tr>
      <td><div class="user-cell">
        <div class="user-avatar" style="background:${u.color||colorFor(u.name)}">${initials(u.name)}</div>
        <strong>${u.name}</strong>
      </div></td>
      <td style="font-size:.85rem">${u.email}</td>
      <td><span class="badge-role ${u.role}">${u.role}</span></td>
      <td>${u.courses}</td>
      <td style="font-size:.82rem">${u.registered}</td>
      <td><span class="badge-status ${u.status}">${u.status}</span></td>
      <td><div class="actions">
        <button class="btn-icon edit"   onclick="editUser(${u.id})"   title="Editar"><i class="fas fa-pen"></i></button>
        <button class="btn-icon delete" onclick="deleteUser(${u.id})" title="Eliminar"><i class="fas fa-trash"></i></button>
      </div></td>
    </tr>
  `).join('') || '<tr><td colspan="7" style="text-align:center;color:var(--text-muted);padding:28px">No hay usuarios</td></tr>';
}

$('user-search').addEventListener('input', renderUsers);
$('user-filter-role').addEventListener('change', renderUsers);

$('btn-add-user').addEventListener('click', () => {
  $('modal-user-title').textContent = 'Agregar Usuario';
  $('form-user').reset();
  $('user-id').value = '';
  openModal('modal-user');
});

function editUser(id) {
  const u = DB.get('users').find(x => x.id === id);
  if (!u) return;
  $('modal-user-title').textContent = 'Modificar Usuario';
  $('user-id').value  = u.id;
  $('u-name').value   = u.name;
  $('u-email').value  = u.email;
  $('u-role').value   = u.role;
  $('u-status').value = u.status;
  openModal('modal-user');
}

function deleteUser(id) {
  const u = DB.get('users').find(x => x.id === id);
  $('delete-confirm-text').textContent = `¿Eliminar al usuario "${u?.name}"?`;
  $('btn-confirm-delete').onclick = () => {
    DB.remove('users', id);
    closeModal('modal-delete');
    renderUsers();
    renderDashboard();
    toast('Usuario eliminado');
  };
  openModal('modal-delete');
}

$('form-user').addEventListener('submit', e => {
  e.preventDefault();
  const id = parseInt($('user-id').value) || null;
  const name = $('u-name').value.trim();
  const data = {
    name, email:$('u-email').value.trim(),
    role:$('u-role').value, status:$('u-status').value,
    color: colorFor(name),
  };
  if (id) { DB.update('users', id, data); toast('Usuario actualizado'); window.AdminSuite?.logAudit('Editar usuario', 'Usuarios', `${data.name} (${data.role})`); }
  else    { DB.add('users', { ...data, courses:0, registered: new Date().toISOString().slice(0,10) }); toast('Usuario agregado'); window.AdminSuite?.logAudit('Crear usuario', 'Usuarios', `${data.name} (${data.role})`); }
  closeModal('modal-user');
  renderUsers();
  renderDashboard();
});

// ============================================================
// SUBSCRIPTIONS
// ============================================================
function renderSubscriptions() {
  populateCourseSelects();
  const plans   = DB.get('plans');
  const users   = DB.get('users');
  const courses = DB.get('courses');
  const subs    = DB.get('subs');

  // Plan cards
  $('subs-plans-grid').innerHTML = plans.map(p => `
    <div class="plan-card ${p.featured ? 'featured' : ''}">
      ${p.featured ? '<span class="plan-badge-featured">Más popular</span>' : ''}
      <div class="plan-name">${p.name}</div>
      <div class="plan-price">$${p.price}<span> / ${p.period}</span></div>
      <ul class="plan-features">
        ${p.features.map(f => `<li><i class="fas fa-check"></i>${f}</li>`).join('')}
      </ul>
      <div class="plan-actions">
        <button class="btn-admin btn-ghost" style="font-size:.8rem;padding:7px 14px" onclick="editPlan(${p.id})"><i class="fas fa-pen"></i> Editar</button>
        <button class="btn-admin btn-danger" style="font-size:.8rem;padding:7px 14px" onclick="deletePlan(${p.id})"><i class="fas fa-trash"></i></button>
      </div>
    </div>
  `).join('');

  // User select
  $('s-user').innerHTML = '<option value="">Selecciona usuario…</option>' +
    users.map(u => `<option value="${u.id}">${u.name}</option>`).join('');
  $('s-plan').innerHTML = '<option value="">Selecciona plan…</option>' +
    plans.map(p => `<option value="${p.id}">${p.name} – $${p.price}/${p.period}</option>`).join('');

  // Subs table
  $('subs-tbody').innerHTML = subs.map(s => {
    const user   = users.find(u => u.id === s.userId);
    const plan   = plans.find(p => p.id === s.planId);
    const course = courses.find(c => c.id === s.courseId);
    return `<tr>
      <td><div class="user-cell">
        <div class="user-avatar" style="background:${user ? (user.color||colorFor(user.name)) : '#888'}">${user ? initials(user.name) : '?'}</div>
        ${user?.name || '—'}
      </div></td>
      <td><strong>${plan?.name || '—'}</strong></td>
      <td style="font-size:.82rem">${course?.name || '—'}</td>
      <td style="font-size:.82rem">${s.start}</td>
      <td style="font-size:.82rem">${s.end}</td>
      <td><span class="badge-status ${s.status}">${s.status}</span></td>
      <td><div class="actions">
        <button class="btn-icon edit"   onclick="editSub(${s.id})"   title="Editar"><i class="fas fa-pen"></i></button>
        <button class="btn-icon delete" onclick="deleteSub(${s.id})" title="Eliminar"><i class="fas fa-trash"></i></button>
      </div></td>
    </tr>`;
  }).join('') || '<tr><td colspan="7" style="text-align:center;color:var(--text-muted);padding:28px">No hay suscripciones</td></tr>';
}

$('btn-add-sub').addEventListener('click', () => {
  $('modal-sub-title').textContent = 'Nueva Suscripción';
  $('form-sub').reset();
  $('sub-id').value = '';
  renderSubscriptions();
  openModal('modal-sub');
});

function editSub(id) {
  const s = DB.get('subs').find(x => x.id === id);
  if (!s) return;
  renderSubscriptions();
  $('modal-sub-title').textContent = 'Modificar Suscripción';
  $('sub-id').value   = s.id;
  $('s-user').value   = s.userId;
  $('s-plan').value   = s.planId;
  $('s-course').value = s.courseId;
  $('s-start').value  = s.start;
  $('s-end').value    = s.end;
  $('s-status').value = s.status;
  openModal('modal-sub');
}

function deleteSub(id) {
  $('delete-confirm-text').textContent = '¿Eliminar esta suscripción?';
  $('btn-confirm-delete').onclick = () => {
    DB.remove('subs', id);
    closeModal('modal-delete');
    renderSubscriptions();
    renderDashboard();
    toast('Suscripción eliminada');
  };
  openModal('modal-delete');
}

function editPlan(id) {
  const p = DB.get('plans').find(x => x.id === id);
  if (!p) { toast('Función de edición de planes disponible próximamente','info'); return; }
  toast(`Editando plan "${p.name}"… (funcionalidad de planes completa en versión backend)`,'info');
}

function deletePlan(id) {
  const p = DB.get('plans').find(x => x.id === id);
  $('delete-confirm-text').textContent = `¿Eliminar el plan "${p?.name}"?`;
  $('btn-confirm-delete').onclick = () => {
    DB.remove('plans', id);
    closeModal('modal-delete');
    renderSubscriptions();
    toast('Plan eliminado');
  };
  openModal('modal-delete');
}

$('form-sub').addEventListener('submit', e => {
  e.preventDefault();
  const id = parseInt($('sub-id').value) || null;
  const data = {
    userId:   parseInt($('s-user').value),
    planId:   parseInt($('s-plan').value),
    courseId: parseInt($('s-course').value),
    start:    $('s-start').value,
    end:      $('s-end').value,
    status:   $('s-status').value,
  };
  if (id) { DB.update('subs', id, data); toast('Suscripción actualizada'); }
  else    { DB.add('subs', data); toast('Suscripción agregada'); }
  closeModal('modal-sub');
  renderSubscriptions();
  renderDashboard();
});

// ============================================================
// CERTIFICATES
// ============================================================
function renderCertPreview() {
  const title   = $('cert-title')?.value  || 'Certificado de Completación';
  const body    = $('cert-body')?.value   || 'Se certifica que [NOMBRE_ESTUDIANTE] ha completado el curso.';
  const signer  = $('cert-signer')?.value || '';
  const sigRole = $('cert-signer-role')?.value || '';
  const color   = $('cert-color')?.value  || '#2563eb';
  const render  = $('cert-preview-render');
  if (!render) return;
  render.style.borderTop = `6px solid ${color}`;
  render.innerHTML = `
    <p class="cert-prev-title" style="color:${color}">${title}</p>
    <p class="cert-prev-body">${body.replace(/\[NOMBRE_ESTUDIANTE\]/g,'<strong>Nombre del Estudiante</strong>').replace(/\[NOMBRE_CURSO\]/g,'<em>Nombre del Curso</em>').replace(/\[FECHA\]/g,new Date().toLocaleDateString('es-MX')).replace(/\[HORAS\]/g,'60')}</p>
    ${signer ? `<p class="cert-prev-signer">${signer}${sigRole ? ' — '+sigRole : ''}</p>` : ''}
  `;
}

function renderCertificates() {
  populateCourseSelects();
  const certs   = DB.get('certs');
  const courses = DB.get('courses');
  $('certs-grid').innerHTML = certs.map(cert => {
    const course = courses.find(c => c.id === cert.courseId);
    const preview = cert.body
      .replace(/\[NOMBRE_ESTUDIANTE\]/g,'<strong>Ana García</strong>')
      .replace(/\[NOMBRE_CURSO\]/g,`<em>${course?.name||''}</em>`)
      .replace(/\[FECHA\]/g,new Date().toLocaleDateString('es-MX'))
      .replace(/\[HORAS\]/g,course?.hours||'—');
    return `<div class="cert-card">
      <div class="cert-card-preview" style="background:linear-gradient(135deg,${cert.color}18,${cert.color}08);border-top:5px solid ${cert.color}">
        <p class="cert-prev-title" style="color:${cert.color}">${cert.title}</p>
        <p class="cert-prev-body">${preview}</p>
        ${cert.signer ? `<p class="cert-prev-signer">${cert.signer}${cert.signerRole?' — '+cert.signerRole:''}</p>` : ''}
      </div>
      <div class="cert-card-footer">
        <div>
          <div class="cert-card-name">${cert.title}</div>
          <div class="cert-card-course">${course?.name || '—'}</div>
        </div>
        <div class="actions">
          <button class="btn-icon edit"   onclick="editCert(${cert.id})"   title="Editar"><i class="fas fa-pen"></i></button>
          <button class="btn-icon delete" onclick="deleteCert(${cert.id})" title="Eliminar"><i class="fas fa-trash"></i></button>
        </div>
      </div>
    </div>`;
  }).join('') || '<p style="color:var(--text-muted);padding:20px">No hay plantillas de certificados.</p>';
}

async function saveServerCertificateTemplate(template) {
  const result = await AuthAPI.apiRequest('api/certificates.php', 'template_save', { template });
  if (!result?.ok) throw new Error(result?.error || 'No se pudo guardar la plantilla en el servidor.');
  return result.template;
}

async function deleteServerCertificateTemplate(courseId) {
  const result = await AuthAPI.apiRequest('api/certificates.php', 'template_delete', { courseId: Number(courseId) });
  if (!result?.ok) throw new Error(result?.error || 'No se pudo eliminar la plantilla del servidor.');
}

async function syncServerCertificateTemplates() {
  try {
    let result = await AuthAPI.apiRequest('api/certificates.php', 'templates_list');
    if (!result?.ok) throw new Error(result?.error || 'No se pudieron cargar las plantillas del servidor.');
    const localTemplates = DB.get('certs');
    const serverTemplates = Array.isArray(result.templates) ? result.templates : [];
    if (!serverTemplates.length && localTemplates.length) {
      for (const template of localTemplates) await saveServerCertificateTemplate(template);
      result = await AuthAPI.apiRequest('api/certificates.php', 'templates_list');
      if (!result?.ok) throw new Error(result?.error || 'No se pudieron actualizar las plantillas.');
    }
    if (Array.isArray(result.templates) && result.templates.length) DB.set('certs', result.templates);
    renderCertificates();
  } catch (error) {
    toast(error.message || 'No se pudieron sincronizar las plantillas de certificados.', 'error');
  }
}

$('btn-add-cert').addEventListener('click', () => {
  $('modal-cert-title').textContent = 'Nueva Plantilla de Certificado';
  $('form-cert').reset();
  $('cert-id').value      = '';
  $('cert-color').value   = '#2563eb';
  populateCourseSelects();
  renderCertPreview();
  openModal('modal-cert');
});

function editCert(id) {
  const cert = DB.get('certs').find(x => x.id === id);
  if (!cert) return;
  $('modal-cert-title').textContent = 'Modificar Plantilla';
  populateCourseSelects();
  $('cert-id').value         = cert.id;
  $('cert-course').value     = cert.courseId;
  $('cert-title').value      = cert.title;
  $('cert-body').value       = cert.body;
  $('cert-signer').value     = cert.signer     || '';
  $('cert-signer-role').value= cert.signerRole || '';
  $('cert-color').value      = cert.color      || '#2563eb';
  $('cert-logo').value       = cert.logo       || '';
  renderCertPreview();
  openModal('modal-cert');
}

function deleteCert(id) {
  const cert = DB.get('certs').find(x => x.id === id);
  $('delete-confirm-text').textContent = `¿Eliminar la plantilla "${cert?.title}"?`;
  $('btn-confirm-delete').onclick = async () => {
    try {
      if (cert) await deleteServerCertificateTemplate(cert.courseId);
      DB.remove('certs', id);
      closeModal('modal-delete');
      renderCertificates();
      renderDashboard();
      toast('Plantilla eliminada');
    } catch (error) {
      toast(error.message || 'No se pudo eliminar la plantilla.', 'error');
    }
  };
  openModal('modal-delete');
}

['cert-title','cert-body','cert-signer','cert-signer-role','cert-color'].forEach(id => {
  $(id)?.addEventListener('input', renderCertPreview);
});

$('form-cert').addEventListener('submit', async e => {
  e.preventDefault();
  const id = parseInt($('cert-id').value) || null;
  const previous = id ? DB.get('certs').find(cert => cert.id === id) : null;
  const data = {
    courseId:   parseInt($('cert-course').value),
    title:      $('cert-title').value.trim(),
    body:       $('cert-body').value.trim(),
    signer:     $('cert-signer').value.trim(),
    signerRole: $('cert-signer-role').value.trim(),
    color:      $('cert-color').value,
    logo:       $('cert-logo').value.trim(),
  };
  const submitButton = $('form-cert').querySelector('[type="submit"]');
  submitButton.disabled = true;
  try {
    const saved = await saveServerCertificateTemplate(data);
    if (previous && Number(previous.courseId) !== Number(saved.courseId)) {
      await deleteServerCertificateTemplate(previous.courseId);
    }
    const current = DB.get('certs');
    const localMatch = current.find(cert => Number(cert.courseId) === Number(saved.courseId));
    if (localMatch) {
      DB.update('certs', localMatch.id, { ...saved, id: localMatch.id });
    } else {
      DB.add('certs', saved);
    }
    closeModal('modal-cert');
    renderCertificates();
    renderDashboard();
    toast(previous ? 'Plantilla actualizada' : 'Plantilla creada');
  } catch (error) {
    toast(error.message || 'No se pudo guardar la plantilla.', 'error');
  } finally {
    submitButton.disabled = false;
  }
});

// ============================================================
// INIT
// ============================================================
populateCourseSelects();
renderDashboard();
if (window.AdminSuite) AdminSuite.init();
syncServerCertificateTemplates();
