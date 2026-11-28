import { ArrowRight } from 'lucide-react';
import { useNavigate } from 'react-router-dom';
import StatusBadge from './StatusBadge.jsx';
import LogoEmpresa from './LogoEmpresa.jsx';
import { formatarBolsa, formatarData } from '../utils/formatters.js';

function VagaCard({ vaga, onVerDetalhes, href, acaoExtra }) {
  const navigate = useNavigate();
  const textoBeneficios = Array.isArray(vaga.beneficios)
    ? vaga.beneficios.join(', ')
    : vaga.beneficios;

  const lidarComClique = () => {
    if (onVerDetalhes) {
      onVerDetalhes(vaga);
    } else if (href) {
      navigate(href);
    }
  };

  return (
    <article
      id={`oportunidade-${vaga.id}`}
      className="card vaga-card h-100"
      aria-labelledby={`vaga-${vaga.id}`}
      onClick={lidarComClique}
      style={{ cursor: onVerDetalhes || href ? 'pointer' : 'default' }}
    >
      <div className="card-body d-flex flex-column">
        <div className="vaga-card-topo">
          <div className="vaga-status">
            {vaga.inscricoes_abertas === false ? <StatusBadge status="Inscrições encerradas" /> : <StatusBadge aberto={vaga.inscricoes_abertas} />}
          </div>
          <div className="vaga-empresa-logo">
            <LogoEmpresa empresa={vaga.empresa} logoEmpresa={vaga.logoEmpresa} tamanho={40} />
          </div>
        </div>
        <h3 id={`vaga-${vaga.id}`}>{vaga.titulo}</h3>
        <p className="vaga-empresa">{vaga.empresa}</p>
        <p className="vaga-local">
          {vaga.modalidade} • {vaga.cidade}
        </p>
        <div className="vaga-metadata">
          <p>
            {vaga.curso} • {vaga.carga_horaria}
          </p>
          <p>Bolsa: {formatarBolsa(vaga.valor_bolsa, textoBeneficios || 'Não informada')}</p>
        </div>
        {vaga.data_limite ? <p className="vaga-prazo">
          Inscrições até <time dateTime={vaga.data_limite}>{formatarData(vaga.data_limite)}</time>
        </p> : vaga.data_publicacao && <p className="vaga-prazo">
          Publicada em <time dateTime={vaga.data_publicacao}>{formatarData(vaga.data_publicacao.slice(0, 10))}</time>
        </p>}
        <div className="d-flex flex-wrap align-items-center justify-content-between gap-3 mt-auto">
        <button
          type="button"
          className="sage-text-link"
          aria-label={`Ver vaga: ${vaga.titulo}`}
          onClick={(e) => {
            e.stopPropagation();
            lidarComClique();
          }}
        >
          Ver vaga <ArrowRight size={14} aria-hidden="true" />
        </button>
        {acaoExtra}
        </div>
      </div>
    </article>
  );
}

export default VagaCard;
