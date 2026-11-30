import { useState } from 'react';
import { Alert } from 'react-bootstrap';
import useConsultaApi from '../../hooks/useConsultaApi.js';
import api from '../../services/api.js';

export default function PedidosOrientacaoProfessor({ aoAceitar }) {
  const { dados, carregando, erro, recarregar } = useConsultaApi('/orientador/solicitacoes');
  const [respondendo, setRespondendo] = useState(null);
  const [erroResposta, setErroResposta] = useState('');

  async function responder(item, decisao) {
    setRespondendo(item.id);
    setErroResposta('');
    try {
      await api.patch(`/orientador/solicitacoes/${item.id}`, { decisao });
      recarregar();
      if (decisao === 'aceitar') aoAceitar?.();
    } catch (falha) { setErroResposta(Object.values(falha.errors || {}).flat().join(' ') || falha.message); }
    finally { setRespondendo(null); }
  }

  return <section className="cartao-sage mb-4" aria-labelledby="pedidos-orientacao-titulo">
    <h2 id="pedidos-orientacao-titulo" className="cartao-sage-titulo">Pedidos de orientação</h2>
    {carregando && <p role="status">Carregando pedidos…</p>}
    {erro && <Alert variant="danger">{erro.message} <button type="button" className="btn btn-link" onClick={recarregar}>Tentar novamente</button></Alert>}
    {erroResposta && <Alert variant="danger">{erroResposta}</Alert>}
    {dados && !dados.length && <p className="mb-0">Nenhum pedido pendente.</p>}
    {dados?.map((item) => <div key={item.id} className="d-flex flex-wrap align-items-center justify-content-between gap-2 border-top py-3">
      <div><strong>{item.aluno}</strong><span className="d-block text-secondary">{item.empresa} · Estágio #{item.estagio_id}</span></div>
      <div className="d-flex gap-2">
        <button type="button" className="btn btn-outline-secondary" disabled={respondendo === item.id} onClick={() => responder(item, 'recusar')}>Recusar</button>
        <button type="button" className="btn btn-success" disabled={respondendo === item.id} onClick={() => responder(item, 'aceitar')}>Aceitar orientação</button>
      </div>
    </div>)}
  </section>;
}
