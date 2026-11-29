(function () {
  'use strict';

  function getHomepageCourses() {
    return Array.from(document.querySelectorAll('#courses-grid .course-card')).map(card => {
      const viewLink = card.querySelector('a[href*="curso.html?id="]');
      const match = viewLink && viewLink.href.match(/[?&]id=(\d+)/);
      const meta = Array.from(card.querySelectorAll('.card-meta span')).map(item => item.textContent.trim());
      return {
        id: match ? match[1] : '',
        name: card.querySelector('.card-body h3')?.textContent.trim() || '',
        description: card.querySelector('.card-body > p')?.textContent.trim() || '',
        category: card.dataset.category === 'organica' ? 'Química Orgánica' : 'Química Inorgánica',
        duration: meta[0] || '—',
        level: meta[1] || '—',
        students: meta[2] || '—',
        price: card.querySelector('.price')?.textContent.trim() || '—',
        url: viewLink ? viewLink.href : ''
      };
    }).filter(course => course.id && course.name);
  }

  function initializeComparison() {
    const button = document.getElementById('compare-courses-button');
    const result = document.getElementById('compare-results');
    const status = document.getElementById('compare-status');
    if (!button || !result || !status) return;

    const courses = getHomepageCourses();
    const selects = [1, 2, 3].map(number => document.getElementById(`compare-course-${number}`));
    selects.forEach((select, index) => {
      if (!select) return;
      const empty = document.createElement('option');
      empty.value = '';
      empty.textContent = index === 2 ? 'No agregar tercer curso' : 'Selecciona un curso';
      select.appendChild(empty);
      courses.forEach(course => {
        const option = document.createElement('option');
        option.value = course.id;
        option.textContent = course.name;
        select.appendChild(option);
      });
      if (index < 2 && courses[index]) select.value = courses[index].id;
    });

    button.addEventListener('click', () => {
      const ids = selects.map(select => select && select.value).filter(Boolean);
      const uniqueIds = new Set(ids);
      if (ids.length < 2) {
        status.textContent = 'Selecciona al menos dos cursos para comparar.';
        result.replaceChildren();
        return;
      }
      if (uniqueIds.size !== ids.length) {
        status.textContent = 'Selecciona cursos diferentes para cada columna.';
        result.replaceChildren();
        return;
      }

      const selected = ids.map(id => courses.find(course => course.id === id)).filter(Boolean);
      const table = document.createElement('table');
      table.className = 'compare-table';
      const head = document.createElement('thead');
      const headRow = document.createElement('tr');
      const blank = document.createElement('th');
      blank.scope = 'col';
      blank.textContent = 'Característica';
      headRow.appendChild(blank);
      selected.forEach(course => {
        const th = document.createElement('th');
        th.scope = 'col';
        th.textContent = course.name;
        headRow.appendChild(th);
      });
      head.appendChild(headRow);
      table.appendChild(head);

      const body = document.createElement('tbody');
      [
        ['Categoría', course => course.category],
        ['Duración', course => course.duration],
        ['Nivel', course => course.level],
        ['Alumnos', course => course.students],
        ['Precio', course => course.price],
        ['Descripción', course => course.description],
      ].forEach(([label, getValue]) => {
        const row = document.createElement('tr');
        const heading = document.createElement('th');
        heading.scope = 'row';
        heading.textContent = label;
        row.appendChild(heading);
        selected.forEach(course => {
          const cell = document.createElement('td');
          cell.textContent = getValue(course);
          row.appendChild(cell);
        });
        body.appendChild(row);
      });
      const actionRow = document.createElement('tr');
      const actionHeading = document.createElement('th');
      actionHeading.scope = 'row';
      actionHeading.textContent = 'Detalles';
      actionRow.appendChild(actionHeading);
      selected.forEach(course => {
        const cell = document.createElement('td');
        const link = document.createElement('a');
        link.href = course.url;
        link.textContent = 'Ver curso';
        cell.appendChild(link);
        actionRow.appendChild(cell);
      });
      body.appendChild(actionRow);
      table.appendChild(body);
      result.replaceChildren(table);
      status.textContent = `Comparando ${selected.length} cursos.`;
    });
  }

  function initializeReadingMode() {
    const button = document.getElementById('reading-mode-toggle');
    if (!button) return;
    const storageKey = 'edupro_reading_mode';
    const setMode = enabled => {
      document.body.classList.toggle('reading-mode', enabled);
      button.setAttribute('aria-pressed', String(enabled));
      button.textContent = enabled ? 'Salir del modo lectura' : 'Activar modo lectura';
    };
    try {
      setMode(localStorage.getItem(storageKey) === 'on');
    } catch (error) {
      setMode(false);
    }
    button.addEventListener('click', () => {
      const enabled = !document.body.classList.contains('reading-mode');
      setMode(enabled);
      try {
        localStorage.setItem(storageKey, enabled ? 'on' : 'off');
      } catch (error) {
        console.warn('No se pudo guardar la preferencia del modo lectura.', error);
      }
    });
  }

  function initializeMotion() {
    if (!('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const selector = '.course-card, .commerce-card, .plan-card, .recommendation-card, .feature-card';
    document.documentElement.classList.add('motion-ready');
    const observer = new IntersectionObserver(entries => {
      entries.forEach(entry => {
        if (!entry.isIntersecting) return;
        entry.target.classList.add('is-visible');
        observer.unobserve(entry.target);
      });
    }, { threshold: 0.12 });
    let order = 0;
    const observeElements = root => {
      const elements = [];
      if (root instanceof Element && root.matches(selector)) elements.push(root);
      if (root.querySelectorAll) elements.push(...root.querySelectorAll(selector));
      elements.forEach(element => {
        if (element.classList.contains('motion-reveal')) return;
        element.classList.add('motion-reveal');
        element.style.setProperty('--motion-delay', `${(order++ % 4) * 55}ms`);
        observer.observe(element);
      });
    };
    observeElements(document);
    const mutations = new MutationObserver(records => {
      records.forEach(record => record.addedNodes.forEach(observeElements));
    });
    mutations.observe(document.body, { childList: true, subtree: true });
  }

  initializeComparison();
  initializeReadingMode();
  initializeMotion();
})();
