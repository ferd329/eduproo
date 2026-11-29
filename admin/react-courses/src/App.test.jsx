import React from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import App from './App.jsx';

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe('App', () => {
  it('muestra el catálogo público cargado desde la API', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({
      ok: true,
      json: async () => ({
        ok: true,
        courses: [{
          id: 1,
          name: 'Química Orgánica I',
          category: 'Química Orgánica',
          instructor: 'Dra. Ana Ruiz',
          description: 'Fundamentos de química orgánica.',
          hours: 40,
          level: 'Principiante',
          price: 1800,
          status: 'activo',
        }],
      }),
    }));

    render(<MemoryRouter><App /></MemoryRouter>);

    expect(await screen.findByRole('heading', { name: 'Catálogo de cursos' })).toBeInTheDocument();
    expect(await screen.findByText('Química Orgánica I')).toBeInTheDocument();
  });
});
