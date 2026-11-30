import { useEffect, useState } from 'react';
import { Alert } from 'react-bootstrap';
import api from '../../services/api.js';

export default function SecaoOrientacaoEstagio({ estagio, aoAceite }) {
  const [orientadores, setOrientadores] = useState([]);
  const [solicitacao, setSolicitacao] = useState(null);
  const [orientadorId, setOrientadorId] = useState('');
  const [carregando, setCarregando] = useState(true);
  const [enviando, setEnviando] = useState(false);
  const [erro, setErro] = useState('');
  const [versao, setVersao] = useState(0);

  useEffect(() => {
    const controller = new AbortController();
    Promise.all([
      api.get('/aluno/orientadores-disponiveis', { signal: controller.signal }),
      api.get(`/estagios/${estagio.id}/solicitacao-orientador`, { signal: controller.signal }),
    ]).then(([lista, atual]) => {
      if (controller.signal.aborted) return;
      setOrientadores(lista.data.data);
      setSolicitacao(atual.data.data);
      if (atual.data.data?.status === 'ACEITA') aoAceite?.();
      setErro('');
    }).catch((falha) => { if (!controller.signal.aborted) setErro(falha.message); })
      .finally(() => { if (!controller.signal.aborted) setCarregando(false); });
    return () => controller.abort();
  }, [estagio.id, versao, aoAceite]);

  async function enviar(evento) {
    evento.preventDefault();
    setEnviando(true);
    setErro('');
    try {
      await api.post(`/estagios/${estagio.id}/solicitacao-orientador`, { professor_orientador_id: Number(orientadorId) });
      setVersao((atual) => atual + 1);
    } catch (falha) {
      setErro(Object.values(falha.errors || {}).flat().join(' ') || falha.message);
    } finally { setEnviando(false); }
  }

  return <section className="cartao-sage mb-4" aria-labelledby="solicitacao-orientador-titulo">
    <h2 id="solicitacao-orientador-titulo" className="cartao-sage-titulo">Professor orientador</h2>
    <p>Solicite a orientação de um professor para iniciar a documentação deste estágio.</p>
    {carregando && <p role="status">Carregando orientadores…</p>}
    {erro && <Alert variant="danger">{erro}</Alert>}
    {solicitacao?.status === 'PENDENTE' ? <Alert variant="info">Solicitação enviada a {solicitacao.professor}. Aguarde a resposta do professor. <button type="button" className="btn btn-link p-0" onClick={() => setVersao((atual) => atual + 1)}>Verificar resposta</button></Alert> : <>
      {solicitacao?.status === 'RECUSADA' && <Alert variant="warning">{solicitacao.professor} recusou a solicitação. Você pode escolher outro professor.</Alert>}
      {!carregando && !orientadores.length && <p>Nenhum professor disponível no momento.</p>}
      {!!orientadores.length && <form onSubmit={enviar} className="d-flex flex-wrap align-items-end gap-2">
        <label className="flex-grow-1">Professor disponível
          <select className="form-select mt-1" required value={orientadorId} onChange={(evento) => setOrientadorId(evento.target.value)}>
            <option value="">Selecione um professor</option>
            {orientadores.map((item) => <option key={item.id} value={item.id}>{item.nome} · {item.departamento}</option>)}
          </select>
        </label>
        <button type="submit" className="btn btn-success" disabled={enviando || !orientadorId}>{enviando ? 'Enviando…' : 'Solicitar orientação'}</button>
      </form>}
    </>}
  </section>;
}
