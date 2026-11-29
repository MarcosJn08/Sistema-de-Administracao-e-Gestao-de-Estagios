import { useEffect, useState } from 'react';
import { Alert, Col, Container, Modal, Row, Table } from 'react-bootstrap';
import { CircleAlert, Clock3, Handshake, Pencil, RefreshCw, RotateCcw, Search } from 'lucide-react';
import Header from '../components/Header.jsx';
import Footer from '../components/Footer.jsx';
import CardPequeno from '../components/CardPequeno.jsx';
import Input from '../components/Input/Input.jsx';
import Select from '../components/Select.jsx';
import Button from '../components/Button/Button.jsx';
import StatusBadge from '../components/StatusBadge.jsx';
import Paginacao from '../components/Paginacao.jsx';
import ModalConvenio from '../components/convenio/ModalConvenio.jsx';
import ModalAnaliseConvenio from '../components/convenio/ModalAnaliseConvenio.jsx';
import useConsultaApi from '../hooks/useConsultaApi.js';
import { comFiltros, mensagemApi } from '../services/vagas.js';
import { anexarDocumentoDirecao, apresentarConvenio, decidirConvenio, salvarConvenio, statusConvenio } from '../services/convenios.js';
import '../App.css';
import './PainelConveniosDiretor.css';

const opcoesStatus = [{ valor: '', rotulo: 'Todos' }, ...Object.entries(statusConvenio)
  .map(([valor, { rotulo }]) => ({ valor, rotulo }))];

export default function PainelConveniosDiretor() {
  const [busca, setBusca] = useState('');
  const [status, setStatus] = useState('');
  const [pagina, setPagina] = useState(1);
  const [formulario, setFormulario] = useState(null);
  const [analiseId, setAnaliseId] = useState(null);
  const [detalheAtualizado, setDetalheAtualizado] = useState(null);
  const [mensagem, setMensagem] = useState('');
  const lista = useConsultaApi(comFiltros('/convenios', { busca: busca.trim(), status, page: pagina, per_page: 10 }), { espera: 200 });
  const recarregarLista = lista.recarregar;

  useEffect(() => {
    const intervalo = window.setInterval(() => {
      if (document.visibilityState === 'visible') recarregarLista();
    }, 30000);
    return () => window.clearInterval(intervalo);
  }, [recarregarLista]);
  const detalhe = useConsultaApi(analiseId ? `/convenios/${analiseId}` : null);
  const dados = lista.dados;
  const convenios = (dados?.items ?? []).map(apresentarConvenio);
  const contadores = dados?.contadores;

  const indicadores = [
    { titulo: 'Convênios ativos', valor: contadores?.ATIVO ?? '—', texto: 'Parcerias vigentes e regulares', icone: <Handshake size={23} />, variante: 'verde' },
    { titulo: 'Solicitações pendentes', valor: contadores ? contadores.PENDENTE_ANALISE + contadores.AJUSTES_SOLICITADOS : '—', texto: 'Em análise ou aguardando ajustes', icone: <Clock3 size={23} />, variante: 'ambar' },
    { titulo: 'Convênios vencidos / expirados', valor: contadores?.EXPIRADO ?? '—', texto: 'Atingiram o prazo limite de vigência', icone: <CircleAlert size={23} />, variante: 'vermelho' },
  ];

  function atualizarLista(resposta) {
    setMensagem(resposta.message);
    setPagina(1);
    lista.recarregar();
  }

  return (
    <div className="painel-convenios d-flex flex-column min-vh-100">
      <Header paginaAtiva="Empresas" />
      <main className="flex-grow-1 py-4">
        <Container className="px-3 painel-convenios-container">
          <div className="painel-convenios-cabecalho">
            <div><h1>Listagem de convênios</h1><p>Visualize e controle as entidades parceiras concedentes de estágio</p></div>
            <Button tipo="botao-acao-contorno" className="gap-2" disabled={lista.carregando} onClick={lista.recarregar}>
              <RefreshCw size={17} aria-hidden="true" /> Atualizar lista
            </Button>
          </div>
          <Row className="g-4 mb-4">{indicadores.map((indicador) => <Col key={indicador.titulo} xs={12} md={4}>
            <CardPequeno {...indicador} />
          </Col>)}</Row>
          {mensagem && <Alert variant="success" dismissible onClose={() => setMensagem('')} role="status">{mensagem}</Alert>}
          {lista.erro && <Alert variant="danger" role="alert">{mensagemApi(lista.erro)}{' '}
            <button type="button" className="btn btn-link" onClick={lista.recarregar}>Tentar novamente</button></Alert>}

          <section className="cartao-sage" aria-labelledby="filtros-convenios-titulo">
            <h2 id="filtros-convenios-titulo" className="cartao-sage-titulo d-flex align-items-center gap-2"><Search size={20} /> Pesquisa e filtros</h2>
            <Row className="g-3 align-items-end">
              <Col xs={12} lg={8}><Input id="busca-convenios" titulo="Buscar convênio" tipo="search"
                placeholder="Razão social, CNPJ/CPF, representante ou processo" maxLength={100}
                value={busca} onChange={(evento) => { setBusca(evento.target.value); setPagina(1); }}
                onSubmit={(evento) => evento.preventDefault()} className="mb-0" /></Col>
              <Col xs={12} lg={4}><Select id="status-convenios" titulo="Status" value={status}
                onChange={(evento) => { setStatus(evento.target.value); setPagina(1); }} className="mb-0" opcoes={opcoesStatus} /></Col>
            </Row>
          </section>

          <section className="cartao-sage" aria-labelledby="lista-convenios-titulo">
            <div className="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-3">
              <div><h2 id="lista-convenios-titulo" className="cartao-sage-titulo mb-1">Convênios cadastrados</h2>
                <p className="text-secondary small mb-0" role="status">
                  {lista.carregando ? 'Carregando convênios…' : dados && `${dados.total} convênio(s) encontrado(s)`}
                </p>
              </div>
              {(busca || status) && <Button tipo="botao-sage-verde" className="gap-2"
                onClick={() => { setBusca(''); setStatus(''); setPagina(1); }}><RotateCcw size={15} /> Limpar filtros</Button>}
            </div>
            <p className="d-lg-none text-secondary small">Deslize a tabela para ver todas as informações e ações.</p>
            <div className="tabela-sage-container" tabIndex={0} role="region" aria-label="Tabela de convênios">
              <Table className="tabela-sage painel-convenios-tabela">
                <caption className="visually-hidden">Convênios e solicitações de parceria do campus</caption>
                <thead><tr><th>CNPJ/CPF</th><th>Razão social / nome</th><th>Tipo</th><th>Início</th><th>Vencimento</th><th>Status</th><th>Ações</th></tr></thead>
                <tbody>
                  {convenios.map((convenio) => <tr key={convenio.id}>
                    <td>{convenio.documento}</td><td className="fw-bold">{convenio.razaoSocial}</td><td>{convenio.tipo}</td>
                    <td>{convenio.inicio}</td><td>{convenio.vencimento}</td>
                    <td><StatusBadge status={convenio.status} variante={convenio.variante} /></td>
                    <td><div className="painel-convenios-acoes">
                      <button type="button" className="convenio-acao convenio-acao-principal" onClick={() => { setDetalheAtualizado(null); setAnaliseId(convenio.id); }}>
                        {convenio.podeDecidir ? 'Avaliar proposta' : 'Ver detalhes'}
                      </button>
                      <button type="button" className="convenio-acao-icone" title="Editar número do processo"
                        aria-label={`Editar número do processo de ${convenio.razaoSocial}`} onClick={() => setFormulario({ modo: 'editar', convenio })}>
                        <Pencil size={18} aria-hidden="true" />
                      </button>
                      {convenio.podeRenovar && <button type="button" className="convenio-acao-icone" title="Renovar convênio"
                        aria-label={`Renovar convênio de ${convenio.razaoSocial}`} onClick={() => setFormulario({ modo: 'renovar', convenio })}>
                        <RefreshCw size={18} aria-hidden="true" />
                      </button>}
                    </div></td>
                  </tr>)}
                  {dados?.total === 0 && <tr><td colSpan={7} className="text-center py-5">
                    <CircleAlert size={32} className="text-secondary mb-3" aria-hidden="true" />
                    <p className="fw-bold mb-1">Nenhum convênio encontrado</p><p className="text-secondary mb-0">Altere a busca ou limpe os filtros.</p>
                  </td></tr>}
                </tbody>
              </Table>
            </div>
            {dados && <Paginacao paginaAtual={dados.pagina} totalPaginas={dados.paginas} aoMudarPagina={setPagina}
              textoResumo={`Mostrando ${dados.de}–${dados.ate} de ${dados.total} convênios`} />}
          </section>
        </Container>
      </main>
      {formulario && <ModalConvenio convenio={formulario.convenio} modo={formulario.modo}
        aoSalvar={async (valores) => atualizarLista(await salvarConvenio(formulario.convenio.id, formulario.modo, valores))}
        aoFechar={() => setFormulario(null)} />}
      {analiseId && (detalheAtualizado || detalhe.dados ? <ModalAnaliseConvenio key={analiseId} convenio={apresentarConvenio(detalheAtualizado || detalhe.dados)}
        aoDecidir={async (tipo, valores) => atualizarLista(await decidirConvenio(analiseId, tipo, valores))}
        aoAnexar={async (tipo, arquivo) => {
          const resposta = await anexarDocumentoDirecao(analiseId, tipo, arquivo);
          setDetalheAtualizado(resposta.data);
          lista.recarregar();
          return resposta;
        }}
        aoFechar={() => setAnaliseId(null)} /> : <Modal show onHide={() => setAnaliseId(null)} centered>
        <Modal.Header closeButton closeLabel="Fechar"><Modal.Title>Detalhes do convênio</Modal.Title></Modal.Header>
        <Modal.Body>{detalhe.erro ? <Alert variant="danger">{mensagemApi(detalhe.erro)}{' '}
          <button type="button" className="btn btn-link" onClick={detalhe.recarregar}>Tentar novamente</button></Alert>
          : <p role="status">Carregando proposta…</p>}</Modal.Body>
      </Modal>)}
      <Footer />
    </div>
  );
}
