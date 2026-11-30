import { useState } from 'react';
import { Container } from 'react-bootstrap';
import { Search } from 'lucide-react';
import { useNavigate, useParams } from 'react-router-dom';
import Header from '../components/Header.jsx';
import Footer from '../components/Footer.jsx';
import Botao from "../components/Button/Button.jsx";
import Paginacao from '../components/Paginacao.jsx';
import ListaCandidaturasAluno from '../components/aluno/ListaCandidaturasAluno.jsx';
import ModalCandidatura from '../components/vagas/ModalCandidatura.jsx';
import useCandidaturasAluno from '../hooks/useCandidaturasAluno.js';
import { apresentarStatusCandidatura } from '../utils/candidaturaAluno.js';
import api from '../services/api.js';
import { mensagemApi, statusCandidato } from '../services/vagas.js';
import './MinhasCandidaturasAluno.css';

const ITENS_POR_PAGINA = 8;

export default function MinhasCandidaturasAluno() {
  const [busca, setBusca] = useState('');
  const [status, setStatus] = useState('');
  const [pagina, setPagina] = useState(1);
  const { vagaId } = useParams();
  const navigate = useNavigate();
  const lista = useCandidaturasAluno({ busca, status, excluir_aprovadas: 1, page: pagina, per_page: ITENS_POR_PAGINA }, { espera: 200 });
  const idValido = /^\d+$/.test(vagaId ?? '');
  const detalhe = useCandidaturasAluno({ vaga_id: vagaId, per_page: 1 }, { ativa: idValido });
  const selecionada = detalhe.candidaturas[0];
  const visiveis = lista.candidaturas;
  const [retirando, setRetirando] = useState(null);
  const [aviso, setAviso] = useState('');
  async function retirar(candidatura) {
    if (!window.confirm(`Retirar sua candidatura para ${candidatura.vaga}?`)) return;
    setRetirando(candidatura.id);
    try {
      await api.delete(`/aluno/candidaturas/${candidatura.id}`);
      setAviso('Candidatura retirada.');
      setPagina(1);
      lista.recarregar();
    } catch (erro) {
      setAviso(mensagemApi(erro));
      lista.recarregar();
    } finally {
      setRetirando(null);
    }
  }
  const inicio = (pagina - 1) * ITENS_POR_PAGINA;

  return (
    <div className="minhas-candidaturas-pagina d-flex flex-column min-vh-100">
      <Header paginaAtiva="Candidaturas" />
      <main className="flex-grow-1 py-4">
        <Container className="minhas-candidaturas-container">
          <div className="minhas-candidaturas-cabecalho">
            <div><h1>Minhas candidaturas</h1><p>Você pode concorrer a várias vagas do seu curso. Quando uma empresa aprovar sua candidatura, as demais inscrições em análise serão retiradas automaticamente.</p></div>
            <Botao tipo="botao-sage-verde" onClick={() => navigate('/sage/vagas')}>Explorar vagas</Botao>
          </div>
          {vagaId && (!idValido || (detalhe.dados && !selecionada)) && <div className="alert alert-warning" role="alert">Candidatura não encontrada. Selecione uma das suas inscrições abaixo.</div>}
          {detalhe.carregando && <p role="status">Carregando candidatura…</p>}
          {detalhe.erro && <p role="alert">{mensagemApi(detalhe.erro)} <button type="button" className="btn btn-link" onClick={detalhe.recarregar}>Tentar novamente</button></p>}
          {aviso && <p role="status">{aviso}</p>}
          <section className="cartao-sage" aria-label="Candidaturas enviadas">
              <div className="minhas-candidaturas-filtros">
                <div className="minhas-candidaturas-busca">
                  <label htmlFor="busca-candidaturas" className="visually-hidden">Buscar por vaga ou empresa</label>
                  <Search size={18} aria-hidden="true" />
                  <input id="busca-candidaturas" type="search" className="form-control" placeholder="Buscar por vaga ou empresa…" value={busca} maxLength={100}
                    onChange={(evento) => { setBusca(evento.target.value); setPagina(1); }} />
                </div>
                <div>
                  <label htmlFor="status-candidaturas" className="visually-hidden">Status da candidatura</label>
                  <select id="status-candidaturas" className="form-select" value={status} onChange={(evento) => { setStatus(evento.target.value); setPagina(1); }}>
                    <option value="">Todos os status</option>
                    {Object.entries(statusCandidato).filter(([valor]) => valor !== 'aprovado').map(([valor, item]) => <option key={valor} value={valor}>{apresentarStatusCandidatura(item).texto}</option>)}
                  </select>
                </div>
              </div>
              <p className="minhas-candidaturas-ordem">Mais recentes primeiro</p>
            {lista.carregando ? <p role="status">Carregando candidaturas…</p> : lista.erro ? <p role="alert">
              {mensagemApi(lista.erro)} <button type="button" className="btn btn-link" onClick={lista.recarregar}>Tentar novamente</button>
            </p> : (busca.trim() || status) && !visiveis.length ? <div className="candidaturas-aluno-vazio" role="status">
              <h3>Nenhuma candidatura encontrada</h3><p>Tente outro nome de vaga, empresa ou status.</p>
              <Botao tipo="botao-acao-contorno" onClick={() => { setBusca(''); setStatus(''); setPagina(1); }}>Limpar filtros</Botao>
            </div> : <ListaCandidaturasAluno candidaturas={visiveis} aoRetirar={retirar} retirando={retirando} />}
            {visiveis.length > 0 && <Paginacao paginaAtual={lista.dados.pagina} totalPaginas={lista.dados.paginas} aoMudarPagina={setPagina}
              textoResumo={`Mostrando ${inicio + 1}–${inicio + visiveis.length} de ${lista.dados.total} candidaturas`} />}
          </section>
        </Container>
      </main>
      {selecionada && <ModalCandidatura key={selecionada.vagaId} candidaturaRegistrada={selecionada}
        vaga={{ id: selecionada.vagaId, titulo: selecionada.vaga, empresa: selecionada.empresa }}
        aoFechar={() => navigate('/sage/aluno/candidaturas')}
        aoVoltar={selecionada.publicada ? () => navigate(`/sage/vagas/${selecionada.vagaId}`) : undefined} />}
      <Footer />
    </div>
  );
}
