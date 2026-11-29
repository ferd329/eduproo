// ============================================================
// DATA STORE – simulación de base de datos en localStorage
// ============================================================

const DB = {
  // Inicializa con el catálogo real de química si no existe (o actualiza demo v1)
  init() {
    const cat = window.COURSES_CATALOG;
    const ver = localStorage.getItem('edupro_catalog_version');
    const shouldUpgrade = cat && ver !== String(cat.version);

    if (!localStorage.getItem('edupro_courses') || shouldUpgrade) {
      this.set('courses', cat ? cat.courses : []);
    }
    if (!localStorage.getItem('edupro_topics') || shouldUpgrade) {
      this.set('topics', cat ? cat.topics : []);
    }
    if (!localStorage.getItem('edupro_videos') || shouldUpgrade) {
      this.set('videos', cat ? cat.videos : []);
    }
    if (cat) {
      localStorage.setItem('edupro_catalog_version', String(cat.version));
    }
    if (!localStorage.getItem('edupro_users')) {
      this.set('users', []);
    }
    if (!localStorage.getItem('edupro_plans')) {
      this.set('plans', [
        { id:1, name:'Básico', price:299, period:'mes', featured:false, features:['Acceso a 1 curso','Foros de discusión','Certificado digital'] },
        { id:2, name:'Pro', price:699, period:'mes', featured:true,  features:['Acceso a todos los cursos','Soporte prioritario','Certificados verificados','Descargas de material'] },
        { id:3, name:'Anual', price:4999, period:'año', featured:false, features:['Todo lo del plan Pro','Ahorra 30%','Acceso anticipado a nuevos cursos'] },
      ]);
    }
    if (!localStorage.getItem('edupro_subs')) {
      this.set('subs', []);
    }
    if (!localStorage.getItem('edupro_certs')) {
      this.set('certs', []);
    }
  },

  get(key)       { return JSON.parse(localStorage.getItem(`edupro_${key}`) || '[]'); },
  set(key, data) { localStorage.setItem(`edupro_${key}`, JSON.stringify(data)); },

  nextId(key) {
    const list = this.get(key);
    return list.length ? Math.max(...list.map(x => x.id)) + 1 : 1;
  },

  add(key, item) {
    const list = this.get(key);
    item.id = this.nextId(key);
    list.push(item);
    this.set(key, list);
    return item;
  },

  update(key, id, data) {
    const list = this.get(key).map(x => x.id === id ? { ...x, ...data } : x);
    this.set(key, list);
  },

  remove(key, id) {
    this.set(key, this.get(key).filter(x => x.id !== id));
  },
};
