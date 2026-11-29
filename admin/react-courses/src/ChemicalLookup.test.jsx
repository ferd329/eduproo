import React from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import ChemicalLookup from './ChemicalLookup.jsx';

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe('ChemicalLookup', () => {
  it('consulta PubChem y muestra fórmula y masa molar', async () => {
    const fetchMock = vi.fn().mockResolvedValue({
      ok: true,
      json: async () => ({
        PropertyTable: {
          Properties: [{ CID: 962, MolecularFormula: 'H2O', MolecularWeight: '18.02' }],
        },
      }),
    });
    vi.stubGlobal('fetch', fetchMock);
    render(<ChemicalLookup />);

    fireEvent.change(screen.getByLabelText('Nombre del compuesto'), { target: { value: 'agua' } });
    fireEvent.click(screen.getByRole('button', { name: 'Consultar' }));

    expect(await screen.findByText('H2O')).toBeInTheDocument();
    expect(screen.getByText('18.02 g/mol')).toBeInTheDocument();
    expect(fetchMock).toHaveBeenCalledWith(expect.stringContaining('/name/agua/'));
  });

  it('muestra un error legible si PubChem no encuentra el término', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false }));
    render(<ChemicalLookup />);

    fireEvent.change(screen.getByLabelText('Nombre del compuesto'), { target: { value: 'compuesto inexistente' } });
    fireEvent.click(screen.getByRole('button', { name: 'Consultar' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('No se encontró el compuesto');
  });
});
