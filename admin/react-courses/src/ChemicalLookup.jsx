import React, { useState } from 'react';

export default function ChemicalLookup() {
  const [compound, setCompound] = useState('');
  const [result, setResult] = useState(null);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(false);

  async function searchCompound(event) {
    event.preventDefault();
    const query = compound.trim();
    if (!query) {
      setError('Escribe el nombre de un compuesto.');
      setResult(null);
      return;
    }

    setLoading(true);
    setError('');
    setResult(null);
    try {
      const url = `https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/name/${encodeURIComponent(query)}/property/MolecularFormula,MolecularWeight/JSON`;
      const response = await fetch(url);
      if (!response.ok) throw new Error('No se encontró el compuesto en PubChem.');
      const data = await response.json();
      const properties = data?.PropertyTable?.Properties?.[0];
      if (!properties) throw new Error('PubChem no devolvió propiedades para ese compuesto.');
      setResult(properties);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'No se pudo consultar PubChem.');
    } finally {
      setLoading(false);
    }
  }

  return (
    <section className="panel lookup-panel" aria-labelledby="lookup-title">
      <div>
        <p className="eyebrow">API externa · PubChem</p>
        <h2 id="lookup-title">Consulta un compuesto</h2>
        <p className="muted">Busca una fórmula molecular y masa molar para complementar el contenido.</p>
      </div>
      <form className="lookup-form" onSubmit={searchCompound}>
        <label htmlFor="compound-name">Nombre del compuesto</label>
        <div className="inline-form">
          <input
            id="compound-name"
            value={compound}
            onChange={(event) => setCompound(event.target.value)}
            placeholder="Ej. agua, etanol"
            autoComplete="off"
          />
          <button className="button button-secondary" disabled={loading} type="submit">
            {loading ? 'Buscando…' : 'Consultar'}
          </button>
        </div>
      </form>
      {error && <p className="notice notice-error" role="alert">{error}</p>}
      {result && (
        <dl className="compound-result" aria-live="polite">
          <div><dt>Fórmula molecular</dt><dd>{result.MolecularFormula}</dd></div>
          <div><dt>Masa molar</dt><dd>{result.MolecularWeight} g/mol</dd></div>
          <div><dt>Fuente</dt><dd>PubChem · CID {result.CID}</dd></div>
        </dl>
      )}
    </section>
  );
}
