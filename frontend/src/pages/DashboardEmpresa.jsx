import React, { useState } from 'react';
import { Alert, Row, Col } from 'react-bootstrap';
import { Plus, Briefcase, Users, Filter, Handshake, ShieldCheck } from 'lucide-react';
import Header from '../components/Header.jsx';
import Footer from '../components/Footer.jsx';
import CardMetricaEmpresa from '../components/empresa/CardMetricaEmpresa.jsx';
import TabelaVagasEmpresa from '../components/empresa/TabelaVagasEmpresa.jsx';
import ModalNovaVaga from '../components/empresa/ModalNovaVaga.jsx';
import Button from '../components/Button/Button.jsx';
import api from '../services/api.js';
import useConsultaApi from '../hooks/useConsultaApi.js';
import { comFiltros, mensagemApi } from '../services/vagas.js';
import './DashboardEmpresa.css';

function DashboardEmpresa() {
  const [filtros, setFiltros] = useState({ busca: '', status: '', area: '', page: 1 });
  const [formulario, setFormulario] = useState(null);
  const [ocupado, setOcupado] = useState(false);
  const [erro, setErro] = useState('');
  const consulta = useConsultaApi(comFiltros('/empresa/vagas', filtros), { espera: 200 });
  const consultaMetricas = useConsultaApi('/dashboard/empresa');
  const cursos = useConsultaApi(formulario ? '/empresa/vagas/cursos' : null);
  const supervisores = useConsultaApi(formulario ? '/empresa/vagas/supervisores' : null);
  const convenios = useConsultaApi(formulario ? '/convenios?per_page=1' : null);
  const dados = consulta.dados;
  const metricas = consultaMetricas.dados || dados?.metricas;

  const filtrar = (campos) => setFiltros((atuais) => ({ ...atuais, ...campos, page: campos.page ?? 1 }));
  const lidarComSalvar = async (campos) => {
    if (formulario.vaga) await api.put(`/empresa/vagas/${formulario.vaga.id}`, campos);
    else {
      await api.post('/empresa/vagas', campos);
      setFiltros({ busca: '', status: '', area: '', page: 1 });
    }
    consulta.recarregar();
    consultaMetricas.recarregar();
  };

  const lidarComAlternarStatus = async (vaga, status) => {
    if (ocupado) return;
    const confirmacao = status === 'encerrada' ? 'Encerrar esta vaga definitivamente?' : null;
    if (confirmacao && !window.confirm(confirmacao)) return;
    setOcupado(true);
    setErro('');
    try {
      await api.patch(`/empresa/vagas/${vaga.id}/status`, { status });
      filtrar({ page: 1 });
      consulta.recarregar();
    consultaMetricas.recarregar();
    } catch (falha) {
      setErro(mensagemApi(falha));
    } finally {
      setOcupado(false);
    }
  };

  const linksNavegacaoEmpresa = [
    ['Dashboard', '/sage/empresa'],
    ['Meu convênio', '/sage/empresa/convenio'],
    ['Estagiários', '/sage/empresa/estagiarios'],
  ];

  return (
    <div className="dashboard-empresa-wrapper">
      <Header
        paginaAtiva="Dashboard"
        customLinks={linksNavegacaoEmpresa}
      />

      <main className="flex-grow-1">
        <div className="dashboard-empresa-container">
          <div className="dashboard-empresa-header">
            <div>
              <h1 className="dashboard-empresa-title">Gestão de Vagas</h1>
              <p className="dashboard-empresa-subtitle">
                Gerencie suas vagas publicadas e acompanhe candidatos
              </p>
            </div>

            <button
              type="button"
              className="btn-nova-vaga"
              onClick={() => setFormulario({})}
              disabled={!dados?.cadastro_vinculado || ocupado}
              id="btn-nova-vaga"
            >
              <Plus size={18} strokeWidth={2.5} />
              Nova Vaga
            </button>
          </div>
          {consulta.carregando && <p role="status">Carregando vagas…</p>}
          {consulta.erro && <Alert variant="danger">{mensagemApi(consulta.erro)}{' '}
            <button type="button" className="btn btn-link" onClick={consulta.recarregar}>Tentar novamente</button>
          </Alert>}
          {erro && <Alert variant="danger">{erro}</Alert>}
          {dados && !dados.cadastro_vinculado && <Alert variant="warning">Esta conta ainda não está vinculada a uma empresa concedente. Procure o Núcleo de Estágio.</Alert>}
          {dados?.cadastro_vinculado && !dados.pode_publicar && <Alert variant="warning">É preciso um convênio vigente para publicar vagas. Você ainda pode salvar rascunhos.</Alert>}

          <div className="mb-4">
            <Button tipo="botao-acao-contorno" href="/sage/empresa/convenio" className="gap-2">
              <Handshake size={16} aria-hidden="true" /> Conferir situação do convênio
            </Button>
          </div>

          <Row className="g-4 mb-4">
            <Col xs={12} sm={6} lg={3}>
              <CardMetricaEmpresa
                titulo="Vagas Ativas"
                valor={metricas?.vagas_ativas ?? '—'}
                icone={Briefcase}
                variante="verde"
              />
            </Col>
            <Col xs={12} sm={6} lg={3}>
              <CardMetricaEmpresa
                titulo="Candidatos Totais"
                valor={metricas?.candidatos_totais ?? '—'}
                icone={Users}
                variante="azul"
              />
            </Col>
            <Col xs={12} sm={6} lg={3}>
              <CardMetricaEmpresa
                titulo="Em Triagem"
                valor={metricas?.candidatos_triagem ?? metricas?.em_analise ?? '—'}
                icone={Filter}
                variante="ambar"
              />
            </Col>
            <Col xs={12} sm={6} lg={3}>
              <CardMetricaEmpresa
                titulo="Estagiários Ativos"
                valor={metricas?.estagiarios_ativos ?? metricas?.aprovados ?? '—'}
                icone={Handshake}
                variante="cinza"
              />
            </Col>
          </Row>

          <TabelaVagasEmpresa
            dados={dados}
            filtros={filtros}
            carregando={consulta.carregando}
            ocupado={ocupado}
            aoFiltrar={filtrar}
            onAlternarStatus={lidarComAlternarStatus}
            onEditarVaga={(vaga) => setFormulario({ vaga })}
          />
        </div>
      </main>

      {formulario && <ModalNovaVaga
        aberto
        vaga={formulario.vaga}
        cursos={cursos}
        supervisores={supervisores}
        convenio={convenios.dados?.items?.[0]}
        aoFechar={() => setFormulario(null)}
        aoSalvar={lidarComSalvar}
      />}

      <Footer />
    </div>
  );
}

export default DashboardEmpresa;
