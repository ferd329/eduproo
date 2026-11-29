import React, { useEffect, useRef, useState } from 'react';
import { Link, Navigate, Route, Routes, useNavigate, useParams } from 'react-router-dom';
import ChemicalLookup from './ChemicalLookup.jsx';

const API_URL = '../../api/courses.php';
const EMPTY_COURSE = {
  name: '',
  category: 'Química Orgánica',
  instructor: '',
  description: '',
  hours: 40,
  level: 'Principiante',
  price: 0,
  status: 'activo',
};

async function readResponse(response) {
  const payload = await response.json();
  if (!response.ok || !payload.ok) {
    throw new Error(payload.error || 'La solicitud al servidor no pudo completarse.');
  }
  return payload;
}

function useCourses() {
  const [courses, setCourses] = useState([]);
  const [csrfToken, setCsrfToken] = useState('');
  const [accessToken, setAccessToken] = useState('');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  async function reload() {
    setLoading(true);
    setError('');
    try {
      const payload = await readResponse(await fetch(API_URL, { credentials: 'same-origin' }));
      setCourses(payload.courses);
      setCsrfToken(payload.csrfToken || '');
      setAccessToken(payload.accessToken || '');
      return payload;
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Error al cargar los cursos.');
      return null;
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    reload();
  }, []);

  return { courses, csrfToken, accessToken, loading, error, reload };
}

function Header({ canEdit }) {
  return (
    <header className="app-header">
      <Link className="brand" to="/">EduPro <span>Química</span></Link>
      <nav aria-label="Navegación del catálogo">
        <Link to="/">Cursos</Link>
        {canEdit && <Link className="button button-primary" to="/curso/nuevo">Agregar curso</Link>}
        <a href="../../admin/index.html">Administración clásica</a>
      </nav>
    </header>
  );
}

function Catalog({ courses, canEdit, loading, error, onDelete }) {
  return (
    <main id="main-content" className="page-shell">
      <div className="page-heading">
        <div>
          <p className="eyebrow">React · React Router · MariaDB</p>
          <h1>Catálogo de cursos</h1>
          <p className="muted">Consulta y administra el catálogo persistente del proyecto.</p>
        </div>
        {canEdit && <Link className="button button-primary desktop-add" to="/curso/nuevo">+ Agregar curso</Link>}
      </div>

      {error && (
        <div className="notice notice-error" role="alert">
          {error}
          {error.toLowerCase().includes('conectar') && <p>Importa <code>database/schema.sql</code> en phpMyAdmin y confirma que MySQL esté iniciado en XAMPP.</p>}
          <button className="button button-secondary" onClick={() => window.location.reload()} type="button">Reintentar</button>
        </div>
      )}
      {!canEdit && <p className="notice notice-info">El catálogo se puede consultar sin iniciar sesión. <a href="../../login.html">Inicia sesión como administrador</a> para crear, editar o eliminar cursos.</p>}
      {loading ? <p className="loading" role="status">Cargando cursos…</p> : (
        <div className="course-grid">
          {courses.map((course) => (
            <article className="course-card" key={course.id}>
              <div className="course-card-top">
                <span className="category-tag">{course.category}</span>
                <span className={`status-tag ${course.status}`}>{course.status}</span>
              </div>
              <h2>{course.name}</h2>
              <p className="muted">{course.description}</p>
              <dl className="course-meta">
                <div><dt>Instructor</dt><dd>{course.instructor}</dd></div>
                <div><dt>Duración</dt><dd>{course.hours} horas · {course.level}</dd></div>
                <div><dt>Precio</dt><dd>${Number(course.price).toLocaleString('es-MX')} MXN</dd></div>
              </dl>
              {canEdit && (
                <div className="card-actions">
                  <Link className="button button-secondary" to={`/curso/${course.id}`}>Editar</Link>
                  <button className="button button-danger" onClick={() => onDelete(course)} type="button">Eliminar</button>
                </div>
              )}
            </article>
          ))}
          {!loading && !error && courses.length === 0 && <p className="notice notice-info">Aún no hay cursos en el catálogo.</p>}
        </div>
      )}
      <ChemicalLookup />
    </main>
  );
}

function CourseForm({ courses, csrfToken, loading, onSave }) {
  const { id } = useParams();
  const navigate = useNavigate();
  const nameInput = useRef(null);
  const existing = id ? courses.find((course) => course.id === Number(id)) : null;
  const [course, setCourse] = useState(EMPTY_COURSE);
  const [error, setError] = useState('');
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    if (existing) setCourse({ ...existing, price: Number(existing.price) });
    nameInput.current?.focus();
  }, [existing]);

  if (!csrfToken) return <Navigate to="/" replace />;
  if (loading) return <main className="page-shell"><p className="loading" role="status">Cargando formulario…</p></main>;
  if (id && !existing) return <main className="page-shell"><p className="notice notice-error" role="alert">No se encontró ese curso.</p><Link to="/">Volver al catálogo</Link></main>;

  function updateField(event) {
    const { name, value } = event.target;
    setCourse((current) => ({ ...current, [name]: name === 'hours' || name === 'price' ? Number(value) : value }));
  }

  async function submit(event) {
    event.preventDefault();
    setError('');
    setSaving(true);
    try {
      await onSave(course, id ? Number(id) : null);
      navigate('/');
    } catch (saveError) {
      setError(saveError instanceof Error ? saveError.message : 'No se pudo guardar el curso.');
    } finally {
      setSaving(false);
    }
  }

  return (
    <main id="main-content" className="page-shell form-shell">
      <Link className="back-link" to="/">← Volver al catálogo</Link>
      <h1>{id ? 'Editar curso' : 'Agregar curso'}</h1>
      {error && <p className="notice notice-error" role="alert">{error}</p>}
      <form className="panel course-form" onSubmit={submit}>
        <label>Nombre del curso<input ref={nameInput} name="name" maxLength="160" required value={course.name} onChange={updateField} /></label>
        <div className="form-grid">
          <label>Categoría<input name="category" maxLength="100" required value={course.category} onChange={updateField} /></label>
          <label>Instructor<input name="instructor" maxLength="120" required value={course.instructor} onChange={updateField} /></label>
        </div>
        <label>Descripción<textarea name="description" maxLength="3000" required rows="4" value={course.description} onChange={updateField} /></label>
        <div className="form-grid">
          <label>Horas<input name="hours" type="number" min="1" max="1000" required value={course.hours} onChange={updateField} /></label>
          <label>Nivel<select name="level" value={course.level} onChange={updateField}><option>Principiante</option><option>Intermedio</option><option>Avanzado</option></select></label>
          <label>Precio (MXN)<input name="price" type="number" min="0" max="1000000" step="0.01" required value={course.price} onChange={updateField} /></label>
          <label>Estado<select name="status" value={course.status} onChange={updateField}><option value="activo">Activo</option><option value="inactivo">Inactivo</option></select></label>
        </div>
        <div className="card-actions">
          <button className="button button-primary" disabled={saving} type="submit">{saving ? 'Guardando…' : 'Guardar curso'}</button>
          <Link className="button button-secondary" to="/">Cancelar</Link>
        </div>
      </form>
    </main>
  );
}

export default function App() {
  const { courses, csrfToken, accessToken, loading, error, reload } = useCourses();
  const [actionError, setActionError] = useState('');

  async function saveCourse(course, id) {
    const method = id ? 'PUT' : 'POST';
    const url = id ? `${API_URL}?id=${id}` : API_URL;
    const payload = await readResponse(await fetch(url, {
      method,
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken, Authorization: `Bearer ${accessToken}` },
      body: JSON.stringify(course),
    }));
    if (!await reload()) throw new Error('El curso se guardó, pero no se pudo actualizar el catálogo.');
    return payload.course;
  }

  async function deleteCourse(course) {
    if (!window.confirm(`¿Eliminar "${course.name}"? Esta acción no se puede deshacer.`)) return;
    setActionError('');
    try {
      await readResponse(await fetch(`${API_URL}?id=${course.id}`, {
        method: 'DELETE',
        credentials: 'same-origin',
        headers: { 'X-CSRF-Token': csrfToken, Authorization: `Bearer ${accessToken}` },
      }));
      if (!await reload()) throw new Error('El curso se eliminó, pero no se pudo actualizar el catálogo.');
    } catch (requestError) {
      setActionError(requestError instanceof Error ? requestError.message : 'No se pudo eliminar el curso.');
    }
  }

  return (
    <>
      <Header canEdit={Boolean(csrfToken)} />
      {actionError && <p className="notice notice-error global-notice" role="alert">{actionError}</p>}
      <Routes>
        <Route path="/" element={<Catalog courses={courses} canEdit={Boolean(csrfToken)} loading={loading} error={error} onDelete={deleteCourse} />} />
        <Route path="/curso/nuevo" element={<CourseForm courses={courses} csrfToken={csrfToken} loading={loading} onSave={saveCourse} />} />
        <Route path="/curso/:id" element={<CourseForm courses={courses} csrfToken={csrfToken} loading={loading} onSave={saveCourse} />} />
        <Route path="*" element={<Navigate to="/" replace />} />
      </Routes>
      <footer className="app-footer">EduPro Química · Catálogo administrado con React y PHP</footer>
    </>
  );
}
