import { useState } from 'react';
import { Alert, Col, Container, Row, Table } from 'react-bootstrap';
import { BriefcaseBusiness, CheckCircle2, RotateCcw, Search, TriangleAlert, Users, UserX } from 'lucide-react';
import Header from '../components/Header.jsx';
import Footer from '../components/Footer.jsx';
import CardPequeno from '../components/CardPequeno.jsx';
import Input from '../components/Input/Input.jsx';
import Select from '../components/Select.jsx';
import StatusBadge from '../components/StatusBadge.jsx';
import Button from "../components/Button/Button.jsx";
import Paginacao from '../components/Paginacao.jsx';
import DetalhesAluno from '../components/aluno/DetalhesAluno.jsx';
import PedidosOrientacaoProfessor from '../components/orientador/PedidosOrientacaoProfessor.jsx';
import useConsultaApi from '../hooks/useConsultaApi.js';
import api from '../services/api.js';
import { situacoesEstagio } from '../utils/gestaoAluno.js';
import '../App.css';
import './DashboardProfessor.css';

const ITENS_POR_PAGINA = 10;
const normalizar = (valor) => String(valor ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();

const STATUS_DOCUMENTO = {
  PENDENTE: 'Pendente',
  AGUARDANDO_ORIENTADOR: 'Aguardando orientador',
  EM_ANALISE: 'Em análise',
  DEFERIDO: 'Deferido',
  NECESSITA_AJUSTES: 'Requer ajuste',
  REJEITADO: 'Rejeitado',
  EXPIRADO: 'Expirado',
};
const TIPO_DOCUMENTO = {
  TCE: 'Termo de compromisso',
  PLANO_ATIVIDADES: 'Plano de atividades',
  FICHA_MATRICULA: 'Ficha de matrícula',
  RELATORIO_PARCIAL: 'Relatório parcial',
  RELATORIO_FINAL: 'Relatório final',
  FOLHA_FREQUENCIA: 'Folha de frequência',
};

const dataBrasileira = (data) => data?.split('-').reverse().join('/');

function prepararVinculo(discente, estagio) {
  return {
    ...discente,
    vinculoId: estagio.id,
    situacao: situacoesEstagio[estagio.status] ?? estagio.status,
    estagio: {
      id: estagio.id,
      status: estagio.status,
      empresa: estagio.empresa,
      supervisorEstagio: estagio.supervisor,
      dataInicio: dataBrasileira(estagio.data_inicio),
      dataFim: dataBrasileira(estagio.data_termino),
      motivoEncerramento: estagio.motivo_encerramento,
    },
    progresso: {
      horasConcluidas: discente.horas_curriculares,
      horasEstagio: estagio.horas_cumpridas,
      horasProjeto: discente.horas_projetos_homologadas,
      metaHoras: discente.carga_horaria_exigida,
    },
    documentos: estagio.documentos.map((documento) => ({
      id: documento.id,
      tipo: documento.tipo,
      nome: TIPO_DOCUMENTO[documento.tipo] ?? documento.tipo,
      status: STATUS_DOCUMENTO[documento.status] ?? documento.status,
      data: dataBrasileira(documento.data_envio),
      justificativa: documento.observacoes,
      estagioId: estagio.id,
      temArquivo: documento.tem_arquivo,
      temArquivoOrientador: documento.tem_arquivo_orientador,
      podeAvaliar: documento.pode_avaliar,
    })),
  };
}

export default function DashboardProfessor() {
  const { dados, carregando, erro, recarregar } = useConsultaApi('/orientador/meus-discentes');
  const { dados: metricasDashboard, recarregar: recarregarMetricas } = useConsultaApi('/dashboard/professor');
  const { dados: catalogoCursos } = useConsultaApi('/cursos?per_page=100');
  const discentes = dados ?? [];
  const alunos = discentes.flatMap((discente) => discente.estagios.map((estagio) => prepararVinculo(discente, estagio)));
  const [busca, setBusca] = useState('');
  const [curso, setCurso] = useState('');
  const [periodo, setPeriodo] = useState('');
  const [pagina, setPagina] = useState(1);
  const [selecionadoId, setSelecionadoId] = useState(null);
  const alunoSelecionado = alunos.find((aluno) => aluno.vinculoId === selecionadoId);
  const cursos = [...new Set([
    ...(catalogoCursos ?? []).map((item) => item.nome),
    ...discentes.map((discente) => discente.curso),
  ].filter(Boolean))].sort();
  const periodos = [...new Set(alunos.map((aluno) => aluno.semestre).filter(Boolean))].sort((a, b) => a - b);
  const termo = normalizar(busca);
  const filtrados = alunos.filter((aluno) => (!curso || aluno.curso === curso)
    && (!periodo || String(aluno.semestre) === periodo)
    && [aluno.nome, aluno.matricula].some((valor) => normalizar(valor).includes(termo)));
  const totalPaginas = Math.max(1, Math.ceil(filtrados.length / ITENS_POR_PAGINA));
  const paginaAtual = Math.min(pagina, totalPaginas);
  const inicio = (paginaAtual - 1) * ITENS_POR_PAGINA;
  const visiveis = filtrados.slice(inicio, inicio + ITENS_POR_PAGINA);
  const indicadores = [
    {
      titulo: 'Discentes orientados',
      valor: metricasDashboard?.total_discentes_orientados ?? discentes.length,
      texto: 'Discentes vinculados à sua orientação',
      icone: <Users size={23} />,
      variante: 'azul',
    },
    {
      titulo: 'Estágios ativos',
      valor: metricasDashboard?.estagiarios_ativos ?? alunos.filter((aluno) => aluno.situacao === 'Em estágio ativo').length,
      texto: 'Vínculos regulares vigentes',
      icone: <BriefcaseBusiness size={23} />,
      variante: 'verde',
    },
    {
      titulo: 'Pendências de relatórios',
      valor: metricasDashboard?.pendencias_relatorios ?? alunos.reduce((total, aluno) => total + aluno.documentos.filter((documento) => !['Aprovado', 'Deferido'].includes(documento.status)).length, 0),
      texto: 'Relatórios pendentes de análise',
      icone: <TriangleAlert size={23} />,
      variante: 'ambar',
    },
    {
      titulo: 'Alunos sem vínculo',
      valor: metricasDashboard?.alunos_sem_vinculo ?? alunos.filter((aluno) => aluno.situacao === 'Concluído').length,
      texto: 'Discentes disponíveis para estágio',
      icone: <UserX size={23} />,
      variante: 'cinza',
    },
  ];
  const limparFiltros = () => { setBusca(''); setCurso(''); setPeriodo(''); setPagina(1); };
  const atualizarAluno = async ({ tipo, documentoId, motivo, prazo }) => {
    const status = tipo === 'aprovar' ? 'DEFERIDO' : 'NECESSITA_AJUSTES';
    try {
      await api.patch('/estagios/' + alunoSelecionado.vinculoId + '/documentos/' + documentoId + '/analise', {
        status,
        observacoes: motivo?.trim() || null,
        prazo_reenvio: prazo,
      });
      recarregar();
      recarregarMetricas();
    } catch (error) {
      if (error.status === 403) recarregar();
      throw new Error(Object.values(error.errors || {}).flat().join(' ') || error.message, { cause: error });
    }
  };

  return (
    <div className="dashboard-professor d-flex flex-column min-vh-100">
      <Header paginaAtiva="Dashboard" />
      <main className="flex-grow-1 py-4">
        <Container className="px-3 dashboard-professor-container">
          <div className="mb-4">
            <h1 className="dashboard-professor-titulo">Gerenciar alunos</h1>
            <p className="text-secondary mb-0">Acompanhe os estágios vinculados à sua orientação</p>
          </div>
          <PedidosOrientacaoProfessor aoAceitar={recarregar} />
          {carregando && <p role="status">Carregando seus discentes…</p>}
          {erro && <Alert variant="danger" role="alert">{erro.message} <Button onClick={recarregar}>Tentar novamente</Button></Alert>}
          {dados && <>
          <Row className="g-4 mb-4">{indicadores.map((indicador) => (
            <Col key={indicador.titulo} xs={12} sm={6} lg={3}><CardPequeno {...indicador} /></Col>
          ))}</Row>

          <section className="cartao-sage" aria-label="Discentes orientados">
            <Row className="g-3 mb-4 align-items-end">
              <Col xs={12} lg={6}>
                <div className="dashboard-professor-busca">
                  <Search size={16} aria-hidden="true" />
                  <Input id="buscar-aluno-professor" tipo="search" aria-label="Buscar por nome ou matrícula" placeholder="Buscar por nome ou matrícula..." maxLength={100}
                    className="mb-0" value={busca} onChange={(evento) => { setBusca(evento.target.value); setPagina(1); }} onSubmit={(evento) => evento.preventDefault()} />
                </div>
              </Col>
              <Col xs={12} sm={6} lg={3}>
                <Select id="curso-professor" aria-label="Filtrar por curso" className="mb-0" value={curso}
                  onChange={(evento) => { setCurso(evento.target.value); setPagina(1); }} opcoes={[{ valor: '', rotulo: 'Curso: todos' }, ...cursos]} />
              </Col>
              <Col xs={12} sm={6} lg={3}>
                <Select id="periodo-professor" aria-label="Filtrar por período" className="mb-0" value={periodo}
                  onChange={(evento) => { setPeriodo(evento.target.value); setPagina(1); }}
                  opcoes={[{ valor: '', rotulo: 'Período: todos' }, ...periodos.map((semestre) => ({ valor: String(semestre), rotulo: `${semestre}º semestre` }))]} />
              </Col>
            </Row>
            {(busca || curso || periodo) && <Button tipo="botao-acao-contorno" className="gap-2 mb-3" onClick={limparFiltros}><RotateCcw size={14} aria-hidden="true" /> Limpar filtros</Button>}
            <p className="d-lg-none small text-secondary">Deslize a tabela para ver todas as informações e ações.</p>
            <div className="tabela-sage-container" tabIndex={0} role="region" aria-label="Tabela de alunos, role horizontalmente para ver todas as colunas">
              <Table className="tabela-sage dashboard-professor-tabela">
                <caption className="visually-hidden">Alunos e situação dos estágios</caption>
                <thead><tr>{['Matrícula', 'Nome do aluno', 'Curso', 'Empresa concedente', 'Status', 'Ações'].map((titulo) => <th key={titulo} scope="col">{titulo}</th>)}</tr></thead>
                <tbody>{visiveis.map((aluno) => <tr key={aluno.vinculoId}>
                  <td className="text-nowrap">{aluno.matricula}</td>
                  <td className="fw-semibold">{aluno.nome}</td>
                  <td>{aluno.curso}</td>
                  <td>{aluno.estagio?.empresa || 'Sem vínculo'}</td>
                  <td><StatusBadge status={aluno.situacao} /></td>
                  <td><Button tipo="botao-sage-verde" className="dashboard-professor-perfil" onClick={() => setSelecionadoId(aluno.vinculoId)} aria-label={`Ver perfil de ${aluno.nome}`}>Ver perfil</Button></td>
                </tr>)}</tbody>
              </Table>
              {filtrados.length === 0 && <p className="text-center text-secondary py-4" role="status">
                {discentes.length ? 'Nenhum aluno encontrado para os filtros selecionados.' : 'Nenhum discente vinculado à sua orientação.'}
              </p>}
            </div>
            <Paginacao paginaAtual={paginaAtual} totalPaginas={totalPaginas} aoMudarPagina={setPagina}
              textoResumo={filtrados.length ? `Mostrando ${inicio + 1}–${inicio + visiveis.length} de ${filtrados.length} vínculos` : 'Nenhum vínculo encontrado'} />
          </section>
          </>}
        </Container>
      </main>
      <Footer />
      {alunoSelecionado && <DetalhesAluno key={alunoSelecionado.vinculoId} aberto aluno={alunoSelecionado} perfil="professor"
        aoFechar={() => setSelecionadoId(null)} aoAtualizar={carregando ? undefined : atualizarAluno} aoFinalizarEstagio={recarregar} />}
    </div>
  );
}
