(function () {
  'use strict';

  const code = new URLSearchParams(location.search).get('aff');
  if (!code) return;
  const normalized = code.trim().toUpperCase();
  if (!/^AFF[A-F0-9]{8}$/.test(normalized)) return;
  try {
    localStorage.setItem('edupro_affiliate_code', normalized);
  } catch (error) {
    console.warn('No se pudo guardar la referencia del afiliado.', error);
  }
})();
