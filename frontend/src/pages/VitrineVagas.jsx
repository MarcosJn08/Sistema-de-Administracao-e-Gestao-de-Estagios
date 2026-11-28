import React, { useState } from 'react';
import { useMatch, useNavigate, useParams } from 'react-router-dom';
import { Search, ChevronDown } from 'lucide-react';
import Header from '../components/Header.jsx';
import Footer from '../components/Footer.jsx';
import PaginaNaoEncontrada from './PaginaNaoEncontrada.jsx';
import VagaCard from '../components/VagaCard.jsx';
import ModalDetalhesVaga from '../components/vagas/ModalDetalhesVaga.jsx';
import ModalCandidatura from '../components/vagas/ModalCandidatura.jsx';
import Paginacao from '../components/Paginacao.jsx';
import LogoBranca from '../assets/LogoBranca.png';
import useConsultaApi from '../hooks/useConsultaApi.js';
import { useInscricaoVaga } from '../hooks/useCandidaturasAluno.js';
import { apresentarVaga, comFiltros, mensagemApi, modalidades } from '../services/vagas.js';
import './VitrineVagas.css';

const publicLinks = [
  ['Início', '/sage'],
  ['Vagas', '/sage/vagas'],
  ['Para empresas', '/sage#empresas'],
  ['Contato', '#contato'],
];

function VitrineVagas() {
  const navigate = useNavigate();
  const { vagaId } = useParams();
  const emCandidatura = useMatch('/sage/vagas/:vagaId/candidatura');
  const [busca, setBusca] = useState('');
  const [cursoFiltro, setCursoFiltro] = useState('');
  const [modalidade, setModalidade] = useState('');
  const [pagina, setPagina] = useState(1);
  const idValido = /^\d+$/.test(vagaId ?? '');
  const lista = useConsultaApi(comFiltros('/vagas', { busca, curso_id: cursoFiltro, modalidade, page: pagina }), { publica: true, espera: 200 });
  const cursos = useConsultaApi('/vagas/cursos', { publica: true });
  const detalhes = useConsultaApi(idValido ? `/vagas/${vagaId}` : null, { publica: true });
  const vagaSelecionada = detalhes.dados ? apresentarVaga(detalhes.dados) : null;
  const inscricao = useInscricaoVaga(emCandidatura ? vagaSelecionada : null);
  const vagasFiltradas = lista.dados?.items.map(apresentarVaga) ?? [];

  if (vagaId && (!idValido || detalhes.erro?.status === 404)) return <PaginaNaoEncontrada />;

  return (
    <div className="vitrine-vagas-wrapper">
      <Header paginaAtiva="Vagas" publicLinks={publicLinks} />

      <section className="vitrine-hero">
        <div className="vitrine-hero-container">
          <div className="vitrine-hero-content">
            <h1 className="vitrine-hero-title">
              Encontre e candidate-se às vagas ofertadas pelas empresas parceiras do IFNMG - Campus Almenara.
            </h1>
            <p className="vitrine-hero-subtitle">
              Localize a oportunidade ideal para o seu curso e inicie seu processo de forma 100% digital
            </p>
          </div>
          <div className="vitrine-hero-logo d-none d-lg-flex">
            <img src={LogoBranca} alt="Logo SAGE" />
          </div>
        </div>
      </section>

      <main className="flex-grow-1">
        <div className="vitrine-main-container">
          <div className="vitrine-filtros-bar">
            <div className="vitrine-busca-input-wrapper">
              <Search size={18} className="vitrine-busca-icone" />
              <input
                type="text"
                aria-label="Buscar vagas"
                maxLength={100}
                placeholder="Buscar por título, área ou empresa..."
                value={busca}
                onChange={(e) => { setBusca(e.target.value); setPagina(1); }}
                className="vitrine-busca-input"
              />
            </div>

            <div className="vitrine-filtro-select-wrapper">
              <select
                aria-label="Filtrar por curso"
                value={cursoFiltro}
                onChange={(e) => { setCursoFiltro(e.target.value); setPagina(1); }}
                className="vitrine-filtro-select"
              >
                <option value="">Curso: Todos</option>
                {cursos.dados?.map(({ id, nome }) => (
                  <option key={id} value={id}>
                    {nome}
                  </option>
                ))}
              </select>
              <ChevronDown size={16} className="vitrine-select-chevron" />
            </div>
            <div className="vitrine-filtro-select-wrapper">
              <select aria-label="Filtrar por modalidade" className="vitrine-filtro-select" value={modalidade}
                onChange={(e) => { setModalidade(e.target.value); setPagina(1); }}>
                <option value="">Modalidade: Todas</option>
                {Object.entries(modalidades).map(([valor, nome]) => <option key={valor} value={valor}>{nome}</option>)}
              </select>
              <ChevronDown size={16} className="vitrine-select-chevron" />
            </div>
          </div>

          {detalhes.carregando && <p role="status">Carregando detalhes da vaga…</p>}
          {detalhes.erro && <p role="alert">{mensagemApi(detalhes.erro)} <button type="button" className="btn btn-link" onClick={detalhes.recarregar}>Recarregar vaga</button></p>}
          {cursos.erro && <p role="alert">{mensagemApi(cursos.erro)} <button type="button" className="btn btn-link" onClick={cursos.recarregar}>Recarregar cursos</button></p>}
          <div className="row g-4">
            {lista.carregando ? <p role="status">Carregando vagas…</p> : lista.erro ? <p role="alert">
              {mensagemApi(lista.erro)} <button type="button" className="btn btn-link" onClick={lista.recarregar}>Tentar novamente</button>
            </p> : vagasFiltradas.length > 0 ? (
              vagasFiltradas.map((vaga) => (
                <div key={vaga.id} className="col-12 col-md-6 col-lg-4">
                  <VagaCard vaga={vaga} onVerDetalhes={(vagaAberta) => navigate(`/sage/vagas/${vagaAberta.id}`)} />
                </div>
              ))
            ) : (
              <div className="col-12">
                <div className="vitrine-vazio">
                  <p className="mb-0">Nenhuma vaga encontrada com os filtros selecionados.</p>
                </div>
              </div>
            )}
          </div>
          {lista.dados?.paginas > 1 && <Paginacao paginaAtual={lista.dados.pagina} totalPaginas={lista.dados.paginas}
            aoMudarPagina={setPagina} textoResumo={`${lista.dados.total} vagas encontradas`} />}
        </div>
      </main>

      {emCandidatura && vagaSelecionada ? <ModalCandidatura
        key={vagaSelecionada.id}
        vaga={vagaSelecionada}
        candidaturaRegistrada={inscricao.candidatura}
        impedimento={inscricao.impedimento}
        aoVoltar={() => navigate(`/sage/vagas/${vagaSelecionada.id}`)}
        aoFechar={() => navigate('/sage/vagas')}
      /> : <ModalDetalhesVaga
        key={vagaSelecionada?.id || 'sem-vaga'}
        aberto={Boolean(vagaSelecionada)}
        vaga={vagaSelecionada}
        aoFechar={() => navigate('/sage/vagas')}
      />}

      <Footer />
    </div>
  );
}

export default VitrineVagas;
