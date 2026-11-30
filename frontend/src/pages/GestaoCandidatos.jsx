import React, { useState, useEffect } from 'react';
import { Link, useParams } from 'react-router-dom';
import { Row, Col, Overlay } from 'react-bootstrap';
import {
  Users,
  FileText,
  Handshake,
  CircleX,
  Search,
  ChevronDown,
  CheckCircle2,
  MoreVertical,
  Check,
  X
} from 'lucide-react';
import Header from '../components/Header.jsx';
import Footer from '../components/Footer.jsx';
import CardMetricaEmpresa from '../components/empresa/CardMetricaEmpresa.jsx';
import ModalDetalhesCandidato from '../components/empresa/ModalDetalhesCandidato.jsx';
import Paginacao from '../components/Paginacao.jsx';
import useConsultaApi from '../hooks/useConsultaApi.js';
import { comFiltros, mensagemApi, apresentarCandidato, salvarTriagem, statusCandidato } from '../services/vagas.js';
import './GestaoCandidatos.css';

function GestaoCandidatos({ vagaId }) {
  const [busca, setBusca] = useState('');
  const [filtroStatus, setFiltroStatus] = useState('');
  const [paginaAtual, setPaginaAtual] = useState(1);
  const [mensagemFeedback, setMensagemFeedback] = useState(null);
  const [menuAberto, setMenuAberto] = useState(null);
  const [idModal, setIdModal] = useState(null);
  const [perfilAtualizado, setPerfilAtualizado] = useState(null);
  const [ocupado, setOcupado] = useState(false);
  const itensPorPagina = 10;
  const idValido = /^\d+$/.test(vagaId ?? '');
  const consultaVaga = useConsultaApi(idValido ? `/empresa/vagas/${vagaId}` : null);
  const vagaAtual = consultaVaga.dados;
  const rascunho = vagaAtual?.status === 'rascunho';
  const consulta = useConsultaApi(vagaAtual && !rascunho
    ? comFiltros(`/empresa/vagas/${vagaId}/candidatos`, { busca, status: filtroStatus, page: paginaAtual, per_page: itensPorPagina })
    : null, { espera: 200 });
  const detalhes = useConsultaApi(idModal ? `/empresa/candidatos/${idModal}` : null);
  const candidatoModal = perfilAtualizado?.id === idModal ? perfilAtualizado : detalhes.dados ? apresentarCandidato(detalhes.dados) : null;
  const metricas = consulta.dados?.metricas;
  const candidatosPaginados = consulta.dados?.items.map(apresentarCandidato) ?? [];

  useEffect(() => {
    if (!mensagemFeedback || mensagemFeedback.erro) return;
    const timer = window.setTimeout(() => setMensagemFeedback(null), 3000);
    return () => window.clearTimeout(timer);
  }, [mensagemFeedback]);

  const atualizarStatus = async (id, status) => {
    if (ocupado) return;
    setOcupado(true);
    setMensagemFeedback(null);
    try {
      const atualizado = await salvarTriagem(id, status);
      if (id === idModal) setPerfilAtualizado(atualizado);
      setPaginaAtual(1);
      consulta.recarregar();
      setMensagemFeedback({ texto: `Status de ${atualizado.nome} atualizado.`, cor: '#2e7d32' });
    } catch (erro) {
      setMensagemFeedback({ texto: mensagemApi(erro), cor: '#dc2626', erro: true });
    } finally {
      setOcupado(false);
    }
  };
  const lidarComAprovar = (id) => atualizarStatus(id, 'aprovado');
  const lidarComReprovar = (id) => atualizarStatus(id, 'reprovado');

  const selecionarAcao = (id, status) => {
    setMenuAberto(null);
    atualizarStatus(id, status);
  };

  const renderBadgeStatus = (status) => {
    switch (status) {
      case 'Em Análise':
        return <span className="badge-candidato-analise">Em Análise</span>;
      case 'Aprovado':
        return <span className="badge-candidato-aprovado">Aprovado</span>;
      case 'Reprovado':
        return <span className="badge-candidato-reprovado">Reprovado</span>;
      default:
        return <span>{status}</span>;
    }
  };

  const linksNavegacaoEmpresa = [
    ['Dashboard', '/sage/empresa'],
    ['Estagiários', '/sage/empresa/estagiarios'],
  ];

  return (
    <div className="gestao-candidatos-wrapper">
      <Header
        paginaAtiva="Dashboard"
        customLinks={linksNavegacaoEmpresa}
      />

      <main className="flex-grow-1">
        <div className="gestao-candidatos-container">
          <div className="gestao-candidatos-header">
            <h1 className="gestao-candidatos-title">
              {vagaAtual ? `Candidatos - ${vagaAtual.titulo}` : 'Gestão de Candidatos'}
            </h1>
            {vagaAtual && !rascunho && <p className="gestao-candidatos-subtitle">
              Visualize e gerencie os candidatos inscritos nesta vaga
            </p>}
          </div>

          {!vagaId ? <p>Selecione uma vaga na <Link to="/sage/empresa">Gestão de Vagas</Link> para ver os inscritos.</p>
            : !idValido ? <p role="alert">Vaga não encontrada.</p>
            : consultaVaga.carregando ? <p role="status">Carregando vaga…</p>
            : consultaVaga.erro ? <p className="alert alert-danger" role="alert">
              {mensagemApi(consultaVaga.erro)}{' '}
              <button type="button" className="btn btn-link" onClick={consultaVaga.recarregar}>Tentar novamente</button>
            </p>
            : rascunho ? <p className="alert alert-warning" role="status">
              A vaga está em rascunho. Publique a vaga para receber e visualizar candidaturas.{' '}
              <Link className="alert-link" to="/sage/empresa">Voltar à Gestão de Vagas</Link>
            </p> : vagaAtual && <>
          <Row className="g-4 mb-4">
            <Col xs={12} sm={6} lg={3}>
              <CardMetricaEmpresa
                titulo="Total de Candidatos"
                valor={metricas?.total ?? '—'}
                icone={Users}
                corIcone="#0284c7"
                corFundoIcone="#e0f2fe"
              />
            </Col>
            <Col xs={12} sm={6} lg={3}>
              <CardMetricaEmpresa
                titulo="Em Análise"
                valor={metricas?.em_analise ?? '—'}
                icone={FileText}
                corIcone="#d97706"
                corFundoIcone="#fef3c7"
              />
            </Col>
            <Col xs={12} sm={6} lg={3}>
              <CardMetricaEmpresa
                titulo="Aprovados"
                valor={metricas?.aprovado ?? '—'}
                icone={Handshake}
                corIcone="#16a34a"
                corFundoIcone="#e8f7ee"
              />
            </Col>
            <Col xs={12} sm={6} lg={3}>
              <CardMetricaEmpresa
                titulo="Reprovados"
                valor={metricas?.reprovado ?? '—'}
                icone={CircleX}
                corIcone="#dc2626"
                corFundoIcone="#fee2e2"
              />
            </Col>
          </Row>

          {consulta.erro && <p className="alert alert-danger" role="alert">{mensagemApi(consulta.erro)}{' '}
            <button type="button" className="btn btn-link" onClick={consulta.recarregar}>Tentar novamente</button>
          </p>}
          {detalhes.carregando && <p role="status">Carregando perfil do candidato…</p>}
          {detalhes.erro && <p className="alert alert-danger" role="alert">{mensagemApi(detalhes.erro)}{' '}
            <button type="button" className="btn btn-link" onClick={detalhes.recarregar}>Recarregar perfil</button>
          </p>}
          <div className="card-tabela-candidatos">
            <div className="filtro-candidatos-container">
              <div className="campo-busca-candidato">
                <Search size={18} className="icone-busca-candidato" />
                <input
                  type="text"
                  aria-label="Buscar candidato"
                  maxLength={100}
                  placeholder="Buscar por nome do candidato..."
                  value={busca}
                  onChange={(e) => {
                    setBusca(e.target.value);
                    setPaginaAtual(1);
                  }}
                  id="input-busca-candidato"
                />
              </div>

              <div className="select-status-wrapper">
                <select
                  value={filtroStatus}
                  aria-label="Filtrar candidatos por status"
                  onChange={(e) => {
                    setFiltroStatus(e.target.value);
                    setPaginaAtual(1);
                  }}
                  className="select-status-candidato"
                  id="select-filtro-status"
                >
                  <option value="">Status: Todos</option>
                  {Object.entries(statusCandidato).map(([valor, nome]) => <option key={valor} value={valor}>Status: {nome}</option>)}
                </select>
                <ChevronDown size={16} className="icone-select-chevron" />
              </div>
            </div>

            <div className="table-responsive">
              <table
                className="table align-middle"
                style={{ borderCollapse: 'separate', borderSpacing: '0 4px', width: '100%' }}
              >
                <thead>
                  <tr style={{ borderBottom: '1px solid #f1f5f9' }}>
                    <th
                      style={{
                        color: '#64748b',
                        fontSize: '0.8125rem',
                        fontWeight: 600,
                        padding: '12px 16px',
                        border: 'none',
                        whiteSpace: 'nowrap',
                      }}
                    >
                      Nome
                    </th>
                    <th
                      style={{
                        color: '#64748b',
                        fontSize: '0.8125rem',
                        fontWeight: 600,
                        padding: '12px 16px',
                        border: 'none',
                        whiteSpace: 'nowrap',
                      }}
                    >
                      Curso
                    </th>
                    <th
                      style={{
                        color: '#64748b',
                        fontSize: '0.8125rem',
                        fontWeight: 600,
                        padding: '12px 16px',
                        border: 'none',
                        whiteSpace: 'nowrap',
                      }}
                    >
                      Email
                    </th>
                    <th
                      style={{
                        color: '#64748b',
                        fontSize: '0.8125rem',
                        fontWeight: 600,
                        padding: '12px 16px',
                        border: 'none',
                        whiteSpace: 'nowrap',
                      }}
                    >
                      Data de Inscrição
                    </th>
                    <th
                      style={{
                        color: '#64748b',
                        fontSize: '0.8125rem',
                        fontWeight: 600,
                        padding: '12px 16px',
                        border: 'none',
                        whiteSpace: 'nowrap',
                      }}
                    >
                      Status
                    </th>
                    <th
                      style={{
                        color: '#64748b',
                        fontSize: '0.8125rem',
                        fontWeight: 600,
                        padding: '12px 16px',
                        border: 'none',
                        textAlign: 'right',
                        whiteSpace: 'nowrap',
                      }}
                    >
                      Ações
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {candidatosPaginados.length > 0 ? (
                    candidatosPaginados.map((candidato) => (
                      <tr
                        key={candidato.id}
                        style={{
                          borderBottom: '1px solid #f8fafc',
                          transition: 'background-color 0.15s ease',
                        }}
                      >
                        <td
                          style={{
                            padding: '14px 16px',
                            fontSize: '0.875rem',
                            fontWeight: 600,
                            color: '#0f172a',
                            border: 'none',
                          }}
                        >
                          {candidato.nome}
                        </td>
                        <td
                          style={{
                            padding: '14px 16px',
                            fontSize: '0.875rem',
                            color: '#64748b',
                            border: 'none',
                          }}
                        >
                          {candidato.curso}
                        </td>
                        <td
                          style={{
                            padding: '14px 16px',
                            fontSize: '0.875rem',
                            color: '#64748b',
                            border: 'none',
                          }}
                        >
                          {candidato.email}
                        </td>
                        <td
                          style={{
                            padding: '14px 16px',
                            fontSize: '0.875rem',
                            color: '#64748b',
                            border: 'none',
                          }}
                        >
                          {candidato.dataInscricao}
                        </td>
                        <td style={{ padding: '14px 16px', border: 'none' }}>
                          {renderBadgeStatus(candidato.status)}
                        </td>
                        <td
                          style={{
                            padding: '14px 16px',
                            border: 'none',
                            textAlign: 'right',
                            whiteSpace: 'nowrap',
                          }}
                        >
                          <div className="d-inline-flex align-items-center gap-2">
                            <button
                              type="button"
                               className="btn-ver-perfil"
                               onClick={() => {
                                 if (idModal === candidato.id && detalhes.erro) detalhes.recarregar();
                                 setPerfilAtualizado(null);
                                 setIdModal(candidato.id);
                               }}
                            >
                              Ver Perfil
                            </button>

                            <button
                              type="button"
                              className={`btn-menu-tres-pontos ${menuAberto?.id === candidato.id ? 'ativo' : ''}`}
                              onClick={(e) => {
                                const botao = e.currentTarget;
                                setMenuAberto((atual) => atual?.id === candidato.id ? null : { id: candidato.id, botao });
                              }}
                              disabled={ocupado || candidato.status === 'Retirada'}
                              title="Mais opções"
                              aria-label={`Mais opções para ${candidato.nome}`}
                              aria-expanded={menuAberto?.id === candidato.id}
                              aria-controls={menuAberto?.id === candidato.id ? `acoes-candidato-${candidato.id}` : undefined}
                            >
                              <MoreVertical size={16} aria-hidden="true" />
                            </button>

                            {menuAberto?.id === candidato.id && (
                              <Overlay
                                show
                                target={menuAberto.botao}
                                placement="bottom-end"
                                offset={[0, 4]}
                                popperConfig={{
                                  strategy: 'fixed',
                                  onFirstUpdate: ({ elements }) => elements.popper.querySelector('button')?.focus({ preventScroll: true }),
                                }}
                                flip
                                transition={false}
                                rootClose
                                onHide={(e) => {
                                  if (e.type === 'click' && menuAberto.botao.contains(e.target)) return;
                                  if (e.key === 'Escape') menuAberto.botao.focus({ preventScroll: true });
                                  setMenuAberto((atual) => atual === menuAberto ? null : atual);
                                }}
                              >
                                {({ ref, style, 'data-popper-reference-hidden': oculto }) => (
                                  <div id={`acoes-candidato-${candidato.id}`} ref={ref} style={style}
                                    className="menu-dropdown-acoes" role="group" aria-label={`Ações de ${candidato.nome}`}
                                    data-popper-reference-hidden={oculto}>
                                    <button type="button" className="item-dropdown-acao item-aprovar"
                                      onClick={() => selecionarAcao(candidato.id, 'aprovado')}>
                                      <Check size={16} strokeWidth={2.5} color="#16a34a" />
                                      Aprovar
                                    </button>
                                    <button type="button" className="item-dropdown-acao item-reprovar"
                                      onClick={() => selecionarAcao(candidato.id, 'reprovado')}>
                                      <X size={16} strokeWidth={2.5} color="#dc2626" />
                                      Reprovar
                                    </button>
                                    {candidato.status !== 'Em Análise' && <button type="button" className="item-dropdown-acao"
                                      onClick={() => selecionarAcao(candidato.id, 'em_analise')}>
                                      <FileText size={16} /> Voltar à análise
                                    </button>}
                                  </div>
                                )}
                              </Overlay>
                            )}
                          </div>
                        </td>
                      </tr>
                    ))
                  ) : (
                    <tr>
                      <td
                        colSpan={7}
                        className="text-center py-5 text-secondary"
                        style={{ border: 'none' }}
                      >
                        {consulta.carregando ? 'Carregando candidatos…' : consulta.dados ? 'Nenhum candidato encontrado com os filtros selecionados.' : 'Candidatos indisponíveis.'}
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>

            {consulta.dados && <Paginacao
              paginaAtual={consulta.dados.pagina}
              totalPaginas={consulta.dados.paginas}
              aoMudarPagina={setPaginaAtual}
              textoResumo={`Mostrando ${candidatosPaginados.length} de ${consulta.dados.total} candidatos inscritos`}
            />}
          </div>
          </>}
        </div>
      </main>

      {mensagemFeedback && (
        <div
          className="toast-feedback-candidato"
          style={{ backgroundColor: mensagemFeedback.cor }}
          role={mensagemFeedback.erro ? 'alert' : 'status'}
        >
          <CheckCircle2 size={18} />
          {mensagemFeedback.texto}
        </div>
      )}

      <ModalDetalhesCandidato
        aberto={Boolean(idModal && candidatoModal)}
        candidato={candidatoModal}
        vagaTitulo={vagaAtual?.titulo}
        bloqueado={ocupado || candidatoModal?.status === 'Retirada'}
        aoFechar={() => setIdModal(null)}
        aoAprovar={lidarComAprovar}
        aoReprovar={lidarComReprovar}
      />

      <Footer />
    </div>
  );
}

export default function GestaoCandidatosPagina() {
  const { vagaId } = useParams();
  return <GestaoCandidatos key={vagaId ?? 'lista'} vagaId={vagaId} />;
}
