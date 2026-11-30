import Button from '../Button/Button.jsx';
import VagaCard from '../VagaCard.jsx';
import useConsultaApi from '../../hooks/useConsultaApi.js';
import { apresentarVaga, comFiltros } from '../../services/vagas.js';

export default function VagasSection({ modoAluno = false, cursoAluno, onVerDetalhes, recentes = false }) {
  const endpoint = recentes ? '/public/vagas-recentes' : comFiltros('/vagas', { curso_id: cursoAluno, per_page: 3 });
  const consulta = useConsultaApi(modoAluno && !cursoAluno ? null : endpoint, { publica: true });
  const vagas = recentes ? consulta.dados : consulta.dados?.items;
  const destaques = vagas?.slice(0, 3).map(apresentarVaga) ?? [];
  return (
    <section
      id="vagas"
      className={modoAluno ? 'dashboard-vagas-section' : 'sage-section vagas-section bg-white'}
      aria-labelledby="vagas-titulo"
    >
      <div className={modoAluno ? 'dashboard-vagas-conteudo' : 'container sage-section-container'}>
        <div className="section-heading-row" data-reveal>
          <div>
            {!modoAluno && <p className="section-eyebrow">Oportunidades</p>}
            <h2 id="vagas-titulo">{modoAluno ? 'Vagas para você!' : 'Vagas em destaque'}</h2>
            <p className="section-description">
              {modoAluno
                ? 'Confira vagas compatíveis com seu curso e encontre seu próximo estágio.'
                : 'Encontre oportunidades para começar sua experiência profissional.'}
            </p>
          </div>
          <Button texto={modoAluno ? 'Explorar todas as vagas' : 'Ver todas as vagas'} tipo="botao-sem-fundo-verde" href="/sage/vagas" />
        </div>
        <div id="lista-vagas" className="row g-4 vagas-grid">
          {destaques.map((vaga, index) => (
            <div
              className="col-12 col-md-6 col-lg-4"
              key={vaga.id}
              data-reveal
              style={{ '--reveal-delay': `${index * 80}ms` }}
            >
              <VagaCard vaga={vaga} onVerDetalhes={onVerDetalhes}
                href={onVerDetalhes ? undefined : `/sage/vagas/${vaga.id}`} />
            </div>
          ))}
          {destaques.length === 0 && (
            <p className="section-description">{consulta.carregando ? 'Carregando vagas…'
              : consulta.erro ? 'Não foi possível consultar as vagas.' : 'Nenhuma oportunidade disponível no momento.'}</p>
          )}
        </div>
      </div>
    </section>
  );
}
