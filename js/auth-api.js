// ============================================================
// AUTH API HELPER – resolución de rutas y conexión con Apache/PHP
// ============================================================
(function (global) {
  const scriptEl = document.currentScript;
  const APP_ROOT = scriptEl
    ? new URL('../', scriptEl.src).href
    : new URL('./', global.location.href).href;
  const SUPABASE_SDK_URL = 'https://cdn.jsdelivr.net/npm/@supabase/supabase-js@2';
  let supabaseClientPromise = null;
  let supabaseSdkPromise = null;

  function isSupabaseConfigured() {
    const config = global.EDUPRO_SUPABASE_CONFIG || {};
    return Boolean(config.url && config.anonKey);
  }

  function loadSupabaseSdk() {
    if (global.supabase && global.supabase.createClient) return Promise.resolve(global.supabase);
    if (!supabaseSdkPromise) {
      supabaseSdkPromise = new Promise((resolve, reject) => {
        const script = global.document.createElement('script');
        script.src = SUPABASE_SDK_URL;
        script.onload = () => {
          if (global.supabase && global.supabase.createClient) resolve(global.supabase);
          else reject(new Error('No se pudo cargar Supabase JS.'));
        };
        script.onerror = () => reject(new Error('No se pudo descargar Supabase JS.'));
        global.document.head.appendChild(script);
      });
    }
    return supabaseSdkPromise;
  }

  async function getSupabaseClient() {
    if (!isSupabaseConfigured()) {
      const error = new Error('Configura la URL y la clave pública de Supabase en js/supabase-config.js.');
      error.code = 'SUPABASE_CONFIG_MISSING';
      throw error;
    }
    if (!supabaseClientPromise) {
      supabaseClientPromise = loadSupabaseSdk().then((sdk) => {
        const config = global.EDUPRO_SUPABASE_CONFIG;
        return sdk.createClient(config.url, config.anonKey, {
          auth: { persistSession: true, autoRefreshToken: true, detectSessionInUrl: true },
        });
      });
    }
    return supabaseClientPromise;
  }

  async function supabaseProfile(client, authUser) {
    const { data, error } = await client
      .from('profiles')
      .select('id,email,full_name,role,status')
      .eq('id', authUser.id)
      .single();
    if (error || !data) {
      await client.auth.signOut();
      return { ok: false, error: 'No se encontró el perfil de esta cuenta en Supabase.' };
    }
    if (data.status !== 'activo') {
      await client.auth.signOut();
      return { ok: false, error: 'Tu cuenta está inactiva. Contacta al administrador.' };
    }
    return {
      ok: true,
      user: {
        id: data.id,
        email: data.email,
        name: data.full_name,
        role: data.role,
        status: data.status,
      },
    };
  }

  async function supabaseAuthRequest(action, payload = {}) {
    const client = await getSupabaseClient();
    if (action === 'login') {
      const { data, error } = await client.auth.signInWithPassword({
        email: String(payload.email || '').trim(),
        password: String(payload.password || ''),
      });
      if (error || !data.user) return { ok: false, error: 'Correo o contraseña incorrectos.' };
      return supabaseProfile(client, data.user);
    }
    if (action === 'register') {
      const email = String(payload.email || '').trim();
      const name = String(payload.name || '').trim();
      const password = String(payload.password || '');
      if (!name || !email || password.length < 12) {
        return { ok: false, error: 'Nombre, correo y contraseña de al menos 12 caracteres son requeridos.' };
      }
      const { data, error } = await client.auth.signUp({
        email,
        password,
        options: { data: { name }, emailRedirectTo: appUrl('login.html') },
      });
      if (error) {
        const oneStudentLimit = /profiles_one_student_only|duplicate key/i.test(error.message || '');
        return {
          ok: false,
          error: oneStudentLimit
            ? 'El registro está limitado: ya existe la única cuenta de estudiante.'
            : error.message,
        };
      }
      if (!data.session) {
        return { ok: true, confirmationRequired: true, user: { email, name, role: 'estudiante' } };
      }
      return supabaseProfile(client, data.user);
    }
    if (action === 'logout') {
      const { error } = await client.auth.signOut();
      if (error) return { ok: false, error: error.message };
      return { ok: true };
    }
    if (action === 'verify') {
      const { data, error } = await client.auth.getUser();
      if (error || !data.user) return { ok: false, error: 'No hay sesión activa.' };
      return supabaseProfile(client, data.user);
    }
    if (action === 'forgot') {
      const { error } = await client.auth.resetPasswordForEmail(String(payload.email || '').trim(), {
        redirectTo: appUrl('reset-password.html'),
      });
      return error ? { ok: false, error: error.message } : { ok: true };
    }
    if (action === 'reset') {
      if (payload.password !== payload.password2) return { ok: false, error: 'Las contraseñas no coinciden.' };
      const { error } = await client.auth.updateUser({ password: String(payload.password || '') });
      return error ? { ok: false, error: error.message } : { ok: true };
    }
    if (action === 'update_profile') {
      const { data: authData, error: authError } = await client.auth.getUser();
      if (authError || !authData.user) return { ok: false, error: 'Inicia sesión nuevamente para editar tu perfil.' };
      const name = String(payload.name || '').trim();
      if (name.length < 2 || name.length > 120) return { ok: false, error: 'El nombre debe tener entre 2 y 120 caracteres.' };
      const { error } = await client.from('profiles')
        .update({ full_name: name })
        .eq('id', authData.user.id);
      if (error) return { ok: false, error: error.message };
      await client.auth.updateUser({ data: { name } });
      const profile = await supabaseProfile(client, authData.user);
      if (!profile.ok) return profile;
      return { ok: true, user: { ...profile.user, name } };
    }
    if (action === 'change_password') {
      const email = String(payload.email || '').trim();
      const currentPassword = String(payload.currentPassword || '');
      const password = String(payload.password || '');
      if (password.length < 12) return { ok: false, error: 'La nueva contraseña debe tener al menos 12 caracteres.' };
      if (password !== String(payload.password2 || '')) return { ok: false, error: 'Las contraseñas nuevas no coinciden.' };
      const { error: signInError } = await client.auth.signInWithPassword({ email, password: currentPassword });
      if (signInError) return { ok: false, error: 'La contraseña actual no es correcta.' };
      const { error } = await client.auth.updateUser({ password });
      return error ? { ok: false, error: error.message } : { ok: true };
    }
    const error = new Error('Acción de autenticación no compatible con Supabase: ' + action);
    error.code = 'SUPABASE_ACTION_UNSUPPORTED';
    throw error;
  }

  function appUrl(relPath) {
    return new URL(String(relPath || '').replace(/^\/+/, ''), APP_ROOT).href;
  }

  function getXamppUrlForFile() {
    if (global.location.protocol !== 'file:') return null;
    const norm = decodeURIComponent(global.location.pathname).replace(/\\/g, '/');
    const match = norm.match(/\/htdocs(\/.*)$/i);
    if (!match) return null;
    return 'http://localhost' + match[1] + global.location.search + global.location.hash;
  }

  function getXamppBaseFromFile() {
    if (global.location.protocol !== 'file:') return 'http://localhost/Cursos.com.mx/';
    const norm = decodeURIComponent(global.location.pathname).replace(/\\/g, '/');
    const match = norm.match(/\/htdocs\/([^/]+)\//i);
    return match ? `http://localhost/${match[1]}/` : 'http://localhost/Cursos.com.mx/';
  }

  function getApiCandidates(endpoint = 'api/auth.php') {
    const cleanEndpoint = String(endpoint || 'api/auth.php').replace(/^\/+/, '');
    const candidates = [];
    const proto = global.location.protocol;
    const isHttp = proto === 'http:' || proto === 'https:';

    if (isHttp) {
      candidates.push(appUrl(cleanEndpoint));
    }

    if (global.location.hostname && global.location.hostname !== 'cursos.com.mx') {
      candidates.push('https://cursos.com.mx/' + cleanEndpoint);
    }

    const port = global.location.port;
    const isDevServer = isHttp && port && port !== '80' && port !== '443';
    if (!isHttp || isDevServer) {
      const fileBase = getXamppBaseFromFile();
      candidates.push(
        fileBase + cleanEndpoint,
        'http://localhost/Cursos.com.mx/' + cleanEndpoint,
        'http://127.0.0.1/Cursos.com.mx/' + cleanEndpoint
      );
    }

    return [...new Set(candidates)];
  }

  async function apiRequest(endpoint, action, payload, queryParams) {
    const candidates = getApiCandidates(endpoint);
    const isPost = payload !== undefined && payload !== null;
    const qs = new URLSearchParams({ action, ...(queryParams || {}) }).toString();
    let sawNonJson = false;
    let lastError = null;

    for (const baseUrl of candidates) {
      const url = `${baseUrl}?${qs}`;
      try {
        const res = await fetch(url, isPost
          ? {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify(payload),
            }
          : { method: 'GET' }
        );

        const text = await res.text();
        try {
          return JSON.parse(text);
        } catch (parseErr) {
          sawNonJson = true;
          console.error(`Respuesta no JSON desde ${url}:`, text);
        }
      } catch (netErr) {
        lastError = netErr;
        console.warn(`Error de red consultando ${url}:`, netErr);
      }
    }

    const err = new Error(sawNonJson ? 'INTERNAL_SERVER_ERROR' : 'CONNECTION_ERROR');
    err.code = sawNonJson ? 'INTERNAL_SERVER_ERROR' : 'CONNECTION_ERROR';
    err.cause = lastError;
    throw err;
  }

  function request(action, payload) {
    if (isSupabaseConfigured()) return supabaseAuthRequest(action, payload);
    return apiRequest('api/auth.php', action, payload);
  }

  function paymentRequest(action, payload, queryParams) {
    return apiRequest('api/payments.php', action, payload, queryParams);
  }

  function getErrorMessage(err) {
    if (err && err.code === 'SUPABASE_CONFIG_MISSING') {
      return 'Falta configurar Supabase: agrega la URL del proyecto y la clave pública en js/supabase-config.js.';
    }
    if (err && err.code === 'SUPABASE_ACTION_UNSUPPORTED') {
      return 'Esta función todavía requiere el backend PHP.';
    }
    if (err && err.code === 'INTERNAL_SERVER_ERROR') {
      return 'Error interno del servidor. Revisa la consola.';
    }
    const local = global.location.hostname === 'localhost' || global.location.hostname === '127.0.0.1';
    if (local) {
      return 'No se pudo conectar con Apache en XAMPP. Verifica que Apache esté iniciado y abre el sitio en http://localhost/Cursos.com.mx/';
    }
    return 'No se pudo conectar con el servidor de cursos.com.mx. El dominio debe apuntar al hosting y la carpeta api debe estar publicada con PHP habilitado.';
  }

  // Si se abrió el archivo HTML directamente (file://), redirigir a Apache si está activo
  let redirectingToLocalhost = false;
  (function redirectFileToApache() {
    const target = getXamppUrlForFile();
    if (!target) return;
    const testUrl = getXamppBaseFromFile() + 'api/auth.php?action=test';
    fetch(testUrl)
      .then(r => r.json())
      .then(d => {
        if (d && d.ok) {
          redirectingToLocalhost = true;
          global.location.replace(target);
        }
      })
      .catch(() => {});
  })();

  function getLoggedUser() {
    try {
      const u = JSON.parse(global.localStorage.getItem('edu_user') || 'null');
      return u && u.email ? u : null;
    } catch (e) {
      return null;
    }
  }

  function redirectToLoginForCheckout(targetUrl) {
    const nextUrl = targetUrl || global.location.href;
    global.location.href = appUrl(`login.html?msg=auth_required&next=${encodeURIComponent(nextUrl)}`);
  }

  // Intercepta cualquier clic hacia checkout.html si no hay sesión iniciada
  global.document.addEventListener('click', (e) => {
    const link = e.target.closest && e.target.closest('a[href*="checkout.html"]');
    if (!link) return;
    if (!getLoggedUser()) {
      e.preventDefault();
      const target = new URL(link.getAttribute('href'), global.location.href).href;
      redirectToLoginForCheckout(target);
    }
  });

  global.AuthAPI = {
    appUrl,
    apiRequest,
    request,
    isSupabaseConfigured,
    paymentRequest,
    getLoggedUser,
    redirectToLoginForCheckout,
    getErrorMessage,
    isRedirecting: () => redirectingToLocalhost,
  };
})(window);
