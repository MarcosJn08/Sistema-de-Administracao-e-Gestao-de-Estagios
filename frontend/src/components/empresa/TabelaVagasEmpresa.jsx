import React from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Search, ChevronDown, Pencil, Eye, EyeOff, Users, CircleX } from 'lucide-react';
import StatusBadge from '../StatusBadge.jsx';
import Paginacao from '../Paginacao.jsx';
import { dataBr, statusVaga } from '../../services/vagas.js';

function TabelaVagasEmpresa({ dados, filtros, carregando, ocupado, aoFiltrar, onAlternarStatus, onEditarVaga }) {
  const navigate = useNavigate();
  const vagasPaginadas = dados?.items ?? [];
  const areas = dados?.areas ?? (filtros.area ? [filtros.area] : []);

  const obterBadgeStatus = (status) => {
    switch (status) {
      case 'Ativa':
        return <span className="badge-status badge-status-verde">Ativa</span>;
      case 'Rascunho':
        return <span className="badge-status badge-status-ambar">Rascunho</span>;
      case 'Encerrada':
        return <span className="badge-status badge-status-vermelho">Encerrada</span>;
      default:
        return <StatusBadge status={status} />;
    }
  };

  return (
    <div className="card-tabela-empresa">
      <div className="d-flex flex-column flex-md-row gap-3 mb-4 align-items-stretch align-items-md-center">
        <div
          className="flex-grow-1 d-flex align-items-center"
          style={{
            position: 'relative',
          }}
        >
          <Search
            size={18}
            style={{
              position: 'absolute',
              left: '14px',
              color: '#94a3b8',
              pointerEvents: 'none',
            }}
          />
          <input
            type="text"
            placeholder="Buscar por título da vaga..."
            aria-label="Buscar vagas da empresa"
            maxLength={100}
            value={filtros.busca}
            onChange={(e) => aoFiltrar({ busca: e.target.value })}
            style={{
              width: '100%',
              padding: '10px 14px 10px 42px',
              borderRadius: '8px',
              border: '1px solid #e2e8f0',
              fontSize: '0.875rem',
              color: '#1e293b',
              outline: 'none',
              backgroundColor: '#ffffff',
            }}
          />
        </div>

        <div style={{ position: 'relative', minWidth: '170px' }}>
          <select
            aria-label="Filtrar vagas por status"
            value={filtros.status}
            onChange={(e) => aoFiltrar({ status: e.target.value })}
            style={{
              width: '100%',
              padding: '10px 36px 10px 14px',
              borderRadius: '8px',
              border: '1px solid #e2e8f0',
              fontSize: '0.875rem',
              color: '#1e293b',
              appearance: 'none',
              backgroundColor: '#ffffff',
              cursor: 'pointer',
              fontWeight: 500,
            }}
          >
            <option value="">Status: Todos</option>
            {Object.entries(statusVaga).map(([status, rotulo]) => <option key={status} value={status}>Status: {rotulo}</option>)}
          </select>
          <ChevronDown
            size={16}
            style={{
              position: 'absolute',
              right: '12px',
              top: '50%',
              transform: 'translateY(-50%)',
              color: '#64748b',
              pointerEvents: 'none',
            }}
          />
        </div>

        <div style={{ position: 'relative', minWidth: '170px' }}>
          <select
            aria-label="Filtrar vagas por área"
            value={filtros.area}
            onChange={(e) => aoFiltrar({ area: e.target.value })}
            style={{
              width: '100%',
              padding: '10px 36px 10px 14px',
              borderRadius: '8px',
              border: '1px solid #e2e8f0',
              fontSize: '0.875rem',
              color: '#1e293b',
              appearance: 'none',
              backgroundColor: '#ffffff',
              cursor: 'pointer',
              fontWeight: 500,
            }}
          >
            <option value="">Área: Todas</option>
            {areas.map((area) => <option key={area} value={area}>Área: {area}</option>)}
          </select>
          <ChevronDown
            size={16}
            style={{
              position: 'absolute',
              right: '12px',
              top: '50%',
              transform: 'translateY(-50%)',
              color: '#64748b',
              pointerEvents: 'none',
            }}
          />
        </div>
      </div>

      <div className="table-responsive">
        <table className="table align-middle" style={{ borderCollapse: 'separate', borderSpacing: '0 4px' }}>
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
                Título da Vaga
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
                Área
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
                Inscritos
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
                  whiteSpace: 'nowrap',
                }}
              >
                Data de Publicação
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
            {vagasPaginadas.length > 0 ? (
              vagasPaginadas.map((vaga) => {
                const rascunho = vaga.status === 'rascunho';
                const rotaCandidatos = `/sage/empresa/vagas/${vaga.id}/candidatos`;
                const avisoId = `aviso-candidatos-vaga-${vaga.id}`;
                return (
                <tr
                  key={vaga.id}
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
                    {rascunho ? vaga.titulo : <Link
                      to={rotaCandidatos}
                      className="text-decoration-none"
                      style={{ color: '#0f172a', transition: 'color 0.15s ease' }}
                      onMouseEnter={(e) => (e.currentTarget.style.color = '#2e7d32')}
                      onMouseLeave={(e) => (e.currentTarget.style.color = '#0f172a')}
                      title="Ver candidatos desta vaga"
                    >
                      {vaga.titulo}
                    </Link>}
                  </td>

                  <td
                    style={{
                      padding: '14px 16px',
                      fontSize: '0.875rem',
                      color: '#64748b',
                      border: 'none',
                    }}
                  >
                    {vaga.area}
                  </td>

                  <td style={{ padding: '14px 16px', border: 'none' }}>
                    {rascunho ? <small className="text-secondary" id={avisoId}>
                      Publique a vaga para receber e visualizar candidaturas.
                    </small> : <Link
                      to={rotaCandidatos}
                      className="text-decoration-none"
                      style={{
                        backgroundColor: '#d1f4e0',
                        color: '#0f7b44',
                        padding: '4px 12px',
                        borderRadius: '50rem',
                        fontSize: '0.8125rem',
                        fontWeight: 600,
                        display: 'inline-block',
                        cursor: 'pointer',
                        transition: 'opacity 0.15s ease',
                      }}
                      onMouseEnter={(e) => (e.currentTarget.style.opacity = '0.85')}
                      onMouseLeave={(e) => (e.currentTarget.style.opacity = '1')}
                      title="Ver candidatos desta vaga"
                    >
                      {vaga.candidaturas.total} candidatos
                    </Link>}
                  </td>

                  <td style={{ padding: '14px 16px', border: 'none' }}>
                    {obterBadgeStatus(statusVaga[vaga.status])}
                    {vaga.status === 'ativa' && !vaga.publicada && <small className="d-block text-secondary">Publicação suspensa</small>}
                  </td>

                  <td
                    style={{
                      padding: '14px 16px',
                      fontSize: '0.875rem',
                      color: '#64748b',
                      border: 'none',
                    }}
                  >
                    {dataBr(vaga.data_publicacao)}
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
                        disabled={rascunho}
                        aria-describedby={rascunho ? avisoId : undefined}
                        onClick={() => navigate(rotaCandidatos)}
                        style={{
                          background: 'none',
                          border: 'none',
                          padding: '4px',
                          color: rascunho ? '#94a3b8' : '#64748b',
                          cursor: rascunho ? 'not-allowed' : 'pointer',
                          borderRadius: '4px',
                          display: 'flex',
                          alignItems: 'center',
                          justifyContent: 'center',
                          transition: 'color 0.15s ease',
                        }}
                        title="Gerenciar Candidatos"
                      >
                        <Users size={17} />
                      </button>

                      {vaga.status !== 'encerrada' && <button
                        type="button"
                        onClick={() => onEditarVaga && onEditarVaga(vaga)}
                        disabled={ocupado}
                        style={{
                          background: 'none',
                          border: 'none',
                          padding: '4px',
                          color: '#64748b',
                          cursor: 'pointer',
                          borderRadius: '4px',
                          display: 'flex',
                          alignItems: 'center',
                          justifyContent: 'center',
                          transition: 'color 0.15s ease',
                        }}
                        title="Editar Vaga"
                      >
                        <Pencil size={17} />
                      </button>}

                      {vaga.status !== 'encerrada' && <button
                        type="button"
                        disabled={ocupado || (vaga.status !== 'ativa' && !dados.pode_publicar)}
                        onClick={() => onAlternarStatus(vaga, vaga.status === 'ativa' ? 'pausada' : 'ativa')}
                        style={{
                          background: 'none',
                          border: 'none',
                          padding: '4px',
                          color: '#64748b',
                          cursor: 'pointer',
                          borderRadius: '4px',
                          display: 'flex',
                          alignItems: 'center',
                          justifyContent: 'center',
                          transition: 'color 0.15s ease',
                        }}
                        title={{ ativa: 'Pausar vaga', pausada: 'Retomar vaga', rascunho: 'Publicar vaga' }[vaga.status]}
                      >
                        {vaga.status === 'ativa' ? <EyeOff size={17} /> : <Eye size={17} />}
                      </button>}
                      {vaga.status !== 'encerrada' && <button type="button" className="btn btn-sm text-secondary p-1"
                        disabled={ocupado} onClick={() => onAlternarStatus(vaga, 'encerrada')} title="Encerrar vaga">
                        <CircleX size={17} />
                      </button>}
                    </div>
                  </td>
                </tr>
                );
              })
            ) : (
              <tr>
                <td colSpan={6} className="text-center py-5 text-secondary" style={{ border: 'none' }}>
                  {carregando ? 'Carregando vagas…' : dados ? 'Nenhuma vaga encontrada com os filtros selecionados.' : 'Vagas indisponíveis.'}
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>

      {dados && <Paginacao paginaAtual={dados.pagina} totalPaginas={dados.paginas} aoMudarPagina={(page) => aoFiltrar({ page })}
        textoResumo={`Mostrando ${dados.de}–${dados.ate} de ${dados.total} vagas`} />}
    </div>
  );
}

export default TabelaVagasEmpresa;
