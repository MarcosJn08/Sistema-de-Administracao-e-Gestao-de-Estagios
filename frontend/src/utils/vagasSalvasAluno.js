const prefixoPara = (usuarioId) => `sage:usuario:${usuarioId}:vaga-salva:`;
export const eventoVagasSalvas = 'sage:vagas-salvas-atualizadas';

export function listarVagasSalvas(usuarioId) {
  if (!usuarioId) return [];
  const prefixo = prefixoPara(usuarioId);
  const salvas = [];
  try {
    for (let indice = 0; indice < localStorage.length; indice += 1) {
      const chave = localStorage.key(indice);
      if (!chave?.startsWith(prefixo)) continue;
      try {
        const registro = JSON.parse(localStorage.getItem(chave));
        if (!registro?.vaga || String(registro.vaga.id) !== chave.slice(prefixo.length)
          || typeof registro.vaga.titulo !== 'string' || typeof registro.vaga.empresa !== 'string'
          || !Number.isFinite(Date.parse(registro.salvaEm))) continue;
        // O cartão salvo é uma referência; só o endpoint de detalhes confirma disponibilidade.
        salvas.push({ vaga: { ...registro.vaga, inscricoes_abertas: undefined }, salvaEm: registro.salvaEm });
      } catch {
        // Um registro inválido não impede a consulta das outras vagas.
      }
    }
  } catch {
    return [];
  }
  return salvas.sort((a, b) => Date.parse(b.salvaEm) - Date.parse(a.salvaEm)).map(({ vaga }) => vaga);
}

export function definirVagaSalva(usuarioId, vaga, salvar) {
  if (!usuarioId) throw new Error('Conta de aluno necessária.');
  const chave = `${prefixoPara(usuarioId)}${vaga.id}`;
  if (salvar) localStorage.setItem(chave, JSON.stringify({ vaga, salvaEm: new Date().toISOString() }));
  else localStorage.removeItem(chave);
  window.dispatchEvent(new Event(eventoVagasSalvas));
}
