import { ArrowRight, FilePlus2, FileUp, Search } from 'lucide-react';
import { Link } from 'react-router-dom';
import Button from '../Button/Button.jsx';

const etapas = [
  {
    titulo: 'Encontre uma vaga',
    descricao: 'Explore oportunidades validadas pelo setor de estágios.',
    acao: 'Explorar vagas',
    Icone: Search,
    link: '/sage/vagas',
  },
  {
    titulo: 'Cadastre seu estágio',
    descricao: 'Registre o vínculo, as atividades e a jornada.',
    acao: 'Cadastrar empresa ou estágio',
    Icone: FilePlus2,
    link: '/sage/cadastro/empresa',
  },
  {
    titulo: 'Envie os documentos',
    descricao: 'Faça o upload dos arquivos e acompanhe as assinaturas.',
    acao: 'Acompanhar estágio',
    Icone: FileUp,
    link: '/sage/aluno/estagios',
  },
];

const indicadores = [
  { chave: 'estagios_vigentes', rotulo: 'Estágios vigentes' },
  { chave: 'empresas_conveniadas_ativas', rotulo: 'Empresas conveniadas ativas' },
  { chave: 'vagas_abertas', rotulo: 'Vagas abertas' },
];
const formatador = new Intl.NumberFormat('pt-BR');

export default function ComoFuncionaSection({ consultaEstatisticas }) {
  const { dados, carregando, erro, recarregar } = consultaEstatisticas;
  const falhou = !carregando && (erro || !indicadores.every(({ chave }) => Number.isInteger(dados?.[chave])));

  return (
    <section
      id="como-funciona"
      className="sage-section fluxo-section"
      aria-labelledby="fluxo-titulo"
    >
      <div className="container sage-container">
        <div className="fluxo-heading" data-reveal>
          <p className="section-eyebrow">Como funciona</p>
          <h2 id="fluxo-titulo">
            O SAGE organiza o processo desde a divulgação da oportunidade até o encerramento do
            estágio e o registro da carga horária.
          </h2>
          <p className="section-description">
            Divulgação, vínculo, assinatura e carga horária: cada etapa em um só lugar.
          </p>
        </div>
        <div className="row g-3 fluxo-grid">
          {etapas.map(({ titulo, descricao, acao, Icone, link }, index) => (
            <div
              className="col-12 col-lg-4"
              key={titulo}
              data-reveal
              style={{ '--reveal-delay': `${index * 80}ms` }}
            >
              <article className="card etapa-card h-100">
                <div className="card-body d-flex flex-column">
                  <span className="etapa-icon">
                    <Icone size={23} strokeWidth={1.5} aria-hidden="true" />
                  </span>
                  <h3>{titulo}</h3>
                  <p>{descricao}</p>
                  <Link
                    to={link}
                    className="sage-text-link mt-auto"
                  >
                    {acao} <ArrowRight size={15} aria-hidden="true" />
                  </Link>
                </div>
              </article>
            </div>
          ))}
        </div>
        <div className="mt-4" data-reveal>
          <div role="status" aria-label="Estatísticas do SAGE">
            {carregando && <p className="section-description mb-0">Carregando estatísticas…</p>}
            {falhou && <p className="section-description mb-0">Não foi possível carregar as estatísticas.</p>}
            {!carregando && !falhou && (
              <div className="row g-3">
                {indicadores.map(({ chave, rotulo }) => (
                  <div className="col-12 col-md-4" key={chave}>
                    <dl className="card etapa-card h-100 mb-0 p-3">
                      <dt>{rotulo}</dt>
                      <dd className="fs-3 fw-bold mb-0">{formatador.format(dados[chave])}</dd>
                    </dl>
                  </div>
                ))}
              </div>
            )}
          </div>
          {falhou && (
            <Button
              texto="Tentar novamente"
              tipo="botao-sem-fundo-verde"
              className="mt-2"
              onClick={recarregar}
            />
          )}
        </div>
      </div>
    </section>
  );
}
