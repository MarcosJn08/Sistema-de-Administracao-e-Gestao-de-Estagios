import React, { useEffect, useState } from 'react';
import { useParams, useNavigate, Link } from 'react-router-dom';
import { Row, Col } from 'react-bootstrap';
import { ArrowLeft, CheckCircle2, User } from 'lucide-react';
import Header from '../components/Header.jsx';
import Footer from '../components/Footer.jsx';
import HabilidadesBadges from '../components/aluno/HabilidadesBadges.jsx';
import ExperienciaPerfil from '../components/aluno/ExperienciaPerfil.jsx';
import useConsultaApi from '../hooks/useConsultaApi.js';
import { arquivosDaCandidatura, baixarAnexoCandidatura, mensagemApi, apresentarCandidato, salvarTriagem } from '../services/vagas.js';
import './PerfilCandidato.css';

function PerfilCandidato({ vagaId, candidatoId }) {
  const navigate = useNavigate();
  const consulta = useConsultaApi(/^\d+$/.test(candidatoId ?? '') ? `/empresa/candidatos/${candidatoId}` : null);
  const [atualizado, setAtualizado] = useState(null);
  const [mensagemFeedback, setMensagemFeedback] = useState(null);
  const [ocupado, setOcupado] = useState(false);
  const candidato = atualizado ?? (consulta.dados ? apresentarCandidato(consulta.dados) : null);
  const vagaAtual = candidato?.vaga;

  useEffect(() => {
    if (!mensagemFeedback || mensagemFeedback.erro) return;
    const timer = window.setTimeout(() => setMensagemFeedback(null), 3000);
    return () => window.clearTimeout(timer);
  }, [mensagemFeedback]);

  const atualizarStatus = async (status) => {
    if (ocupado) return;
    setOcupado(true);
    setMensagemFeedback(null);
    try {
      setAtualizado(await salvarTriagem(candidato.id, status));
      setMensagemFeedback({ texto: `Status de ${candidato.nome} atualizado.`, cor: '#2e7d32' });
    } catch (erro) {
      setMensagemFeedback({ texto: mensagemApi(erro), cor: '#dc2626', erro: true });
    } finally {
      setOcupado(false);
    }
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
    <div className="perfil-candidato-wrapper">
      <Header
        paginaAtiva="Dashboard"
        customLinks={linksNavegacaoEmpresa}
      />

      <main className="flex-grow-1">
        <div className="perfil-candidato-container">
          {consulta.carregando ? <p role="status">Carregando perfil…</p> : !vagaAtual || (vagaId && String(vagaAtual.id) !== vagaId) ? <>
            <p className="alert alert-warning" role="alert">{consulta.erro ? mensagemApi(consulta.erro) : 'Candidatura não encontrada para esta vaga.'}</p>
            {consulta.erro && <button type="button" className="btn btn-link" onClick={consulta.recarregar}>Tentar novamente</button>}
            <Link to="/sage/empresa/candidatos">Voltar à gestão de candidatos</Link>
          </> : <>
          <nav className="perfil-candidato-breadcrumbs" aria-label="Navegação estrutural">
            <Link to="/sage/empresa" className="breadcrumb-link">
              Vagas
            </Link>
            <span className="breadcrumb-separator">&gt;</span>
            <Link
              to={`/sage/empresa/vagas/${vagaAtual.id}/candidatos`}
              className="breadcrumb-link"
            >
              {vagaAtual.titulo}
            </Link>
            <span className="breadcrumb-separator">&gt;</span>
            <span className="breadcrumb-active">Perfil do Candidato</span>
          </nav>

          <div className="perfil-candidato-header">
            <h1 className="perfil-candidato-title">Perfil do Candidato</h1>
            {renderBadgeStatus(candidato.status)}
          </div>

          <Row className="g-4 mb-4">
            <Col xs={12} lg={5}>
              <div className="d-flex flex-column gap-4">
                <div className="card-detalhe-candidato">
                  <div className="aluno-header-info">
                    <div className="aluno-avatar-circulo">
                      {candidato.foto ? (
                        <img src={candidato.foto} alt={candidato.nome} />
                      ) : (
                        <div className="aluno-avatar-fallback">
                          {candidato.nome ? candidato.nome.charAt(0) : <User size={32} />}
                        </div>
                      )}
                    </div>
                    <div>
                      <h2 className="aluno-nome-principal">{candidato.nome}</h2>
                      <p className="aluno-matricula-texto">
                        Matrícula: {candidato.matricula}
                      </p>
                    </div>
                  </div>

                  <div className="card-detalhe-divider" />

                  <div className="info-row-item">
                    <span className="info-label">Curso:</span>
                    <span className="info-value">{candidato.curso}</span>
                  </div>

                  <div className="info-row-item">
                    <span className="info-label">Email:</span>
                    <span className="info-value">{candidato.email}</span>
                  </div>

                  <div className="info-row-item">
                    <span className="info-label">Telefone:</span>
                    <span className="info-value">{candidato.telefone || '—'}</span>
                  </div>
                </div>

                <div className="card-detalhe-candidato">
                  <h3 className="card-detalhe-title">Formação e Habilidades</h3>

                  <div className="card-detalhe-divider" />

                  <div className="mb-3">
                    <span className="info-label d-block mb-1">Instituição:</span>
                    <span className="info-value d-block" style={{ textAlign: 'left' }}>
                      {candidato.formacao?.instituicao || '—'}
                    </span>
                  </div>

                  <div className="mb-3">
                    <span className="info-label d-block mb-1">Período / Turma:</span>
                    <span className="info-value d-block" style={{ textAlign: 'left' }}>
                      {candidato.turma || '—'}
                      {candidato.turno && ` · ${candidato.turno}`}
                    </span>
                  </div>

                  <div className="mb-3">
                    <span className="info-label d-block mb-2">Habilidades:</span>
                    {candidato.resumo && <p className="experiencia-perfil-texto">{candidato.resumo}</p>}
                    <HabilidadesBadges habilidades={candidato.habilidades} />
                  </div>

                </div>
                <div className="card-detalhe-candidato">
                  <h3 className="card-detalhe-title">Experiência prévia</h3>
                  <div className="card-detalhe-divider" />
                  <ExperienciaPerfil experiencia={candidato.experiencia}
                    anexos={arquivosDaCandidatura(candidato)} aoBaixar={baixarAnexoCandidatura} />
                </div>
              </div>
            </Col>

            <Col xs={12} lg={7}>
              <div className="d-flex flex-column gap-4">
                <div className="card-detalhe-candidato">
                  <h3 className="card-detalhe-title">Informações da Candidatura</h3>

                  <div className="card-detalhe-divider" />

                  <div className="candidatura-grid mb-4">
                    <div>
                      <div className="candidatura-campo-label">Vaga Solicitada</div>
                      <div className="candidatura-vaga-destaque">
                        {candidato.vagaSolicitada || vagaAtual.titulo}
                      </div>
                    </div>
                    <div>
                      <div className="candidatura-campo-label">Data de Inscrição</div>
                      <div className="candidatura-data-destaque">
                        {candidato.dataInscricao}
                      </div>
                    </div>
                  </div>

                  <div>
                    <div className="candidatura-campo-label mb-2">Carta de Apresentação</div>
                    <p className="carta-apresentacao-texto">
                      {candidato.cartaApresentacao}
                    </p>
                  </div>
                </div>

                <div className="barra-acoes-perfil">
                  <button
                    type="button"
                    className="btn-voltar-listagem"
                    onClick={() =>
                      navigate(`/sage/empresa/vagas/${vagaAtual.id}/candidatos`)
                    }
                  >
                    <ArrowLeft size={18} />
                    Voltar para listagem
                  </button>

                  <div className="botoes-decisao-wrapper">
                    <button
                      type="button"
                      className="btn-reprovar-perfil"
                      disabled={ocupado || candidato.status === 'Reprovado'}
                      onClick={() => atualizarStatus('reprovado')}
                    >
                      Reprovar Candidato
                    </button>
                    <button
                      type="button"
                      className="btn-aprovar-perfil"
                      disabled={ocupado || candidato.status === 'Aprovado'}
                      onClick={() => atualizarStatus('aprovado')}
                    >
                      Aprovar Candidato
                    </button>
                    {candidato.status !== 'Em Análise' && <button type="button" className="btn-voltar-listagem"
                      disabled={ocupado} onClick={() => atualizarStatus('em_analise')}>Voltar à análise</button>}
                  </div>
                </div>
              </div>
            </Col>
          </Row>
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

      <Footer />
    </div>
  );
}

export default function PerfilCandidatoPagina() {
  const { vagaId, candidatoId } = useParams();
  return <PerfilCandidato key={`${vagaId ?? ''}:${candidatoId ?? ''}`} vagaId={vagaId} candidatoId={candidatoId} />;
}
