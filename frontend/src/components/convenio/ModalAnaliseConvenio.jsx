import { useEffect, useRef, useState } from 'react';
import { Modal } from 'react-bootstrap';
import { Building2, CheckCircle2, FileText, RotateCcw, XCircle } from 'lucide-react';
import StatusBadge from '../StatusBadge.jsx';
import Button from '../Button/Button.jsx';
import DevolucaoParaAjustes from '../DevolucaoParaAjustes.jsx';
import { pendenciasConvenio } from '../../utils/devolucao.js';
import { dataBr, mensagemApi } from '../../services/vagas.js';
import { nomesAcoes, nomesDocumentos, obterAnexoConvenio } from '../../services/convenios.js';
import './ModalAnaliseConvenio.css';

const opcoes = ['Solicitação de convênio assinada', ...pendenciasConvenio];

export default function ModalAnaliseConvenio({ convenio, aoDecidir, aoFechar }) {
  const [decisao, setDecisao] = useState(null);
  const [observacoes, setObservacoes] = useState('');
  const [anexo, setAnexo] = useState(null);
  const [carregandoAnexo, setCarregandoAnexo] = useState(false);
  const [erroAnexo, setErroAnexo] = useState('');
  const [erro, setErro] = useState('');
  const [salvando, setSalvando] = useState(false);
  const requisicao = useRef(null);
  const arquivoUrl = useRef(null);

  useEffect(() => () => {
    requisicao.current?.abort();
    if (arquivoUrl.current) URL.revokeObjectURL(arquivoUrl.current);
  }, []);

  async function abrirAnexo(documento) {
    if (carregandoAnexo) return;
    const controller = new AbortController();
    requisicao.current = controller;
    setErroAnexo('');
    setCarregandoAnexo(true);
    try {
      const arquivo = await obterAnexoConvenio(convenio.id, documento.id, controller.signal);
      if (controller.signal.aborted) return;
      if (!['application/pdf', 'image/png', 'image/jpeg'].includes(arquivo.type)) {
        throw new Error('Formato de arquivo não disponível para visualização.');
      }
      if (arquivoUrl.current) URL.revokeObjectURL(arquivoUrl.current);
      arquivoUrl.current = URL.createObjectURL(arquivo);
      setAnexo({ ...documento, url: arquivoUrl.current, pdf: arquivo.type === 'application/pdf' });
    } catch (error) {
      if (!controller.signal.aborted) setErroAnexo(mensagemApi(error));
    } finally {
      if (!controller.signal.aborted) setCarregandoAnexo(false);
    }
  }

  function fecharAnexo() {
    if (arquivoUrl.current) URL.revokeObjectURL(arquivoUrl.current);
    arquivoUrl.current = null;
    setAnexo(null);
  }

  function escolher(tipo) {
    setObservacoes('');
    setErro('');
    setDecisao(tipo);
  }

  async function registrar(tipo, valores) {
    if (salvando) return;
    if (tipo === 'reprovar' && !observacoes.trim()) {
      setErro('Informe o motivo da reprovação.');
      return;
    }
    setErro('');
    setSalvando(true);
    try {
      await aoDecidir(tipo, valores);
      aoFechar();
    } catch (error) {
      setErro(mensagemApi(error));
    } finally {
      setSalvando(false);
    }
  }

  const resumo = [
    ['Razão social / nome', convenio.razaoSocial], ['CNPJ/CPF', convenio.documento],
    ['Representante legal', convenio.representante], ['Submetido em', convenio.submetidoEm],
  ];

  return (
    <Modal show onHide={() => { if (!salvando) aoFechar(); }} centered scrollable size="xl" className="modal-analise-convenio"
      aria-labelledby="modal-analise-convenio-titulo">
      <Modal.Header closeButton={!salvando} closeLabel="Fechar">
        <div className="analise-convenio-cabecalho">
          <div className="analise-convenio-titulo">
            <Modal.Title as="h2" id="modal-analise-convenio-titulo">
              {convenio.podeDecidir ? 'Análise de proposta de convênio' : 'Detalhes do convênio'}
            </Modal.Title>
            <StatusBadge status={convenio.status} variante={convenio.variante} />
          </div>
          <p>{convenio.razaoSocial} · Protocolo #{convenio.id}</p>
        </div>
      </Modal.Header>
      <Modal.Body>
        <div className="analise-convenio-grid">
          <section className="analise-convenio-cartao" aria-labelledby="dados-proponente-titulo">
            <h3 id="dados-proponente-titulo"><Building2 size={18} aria-hidden="true" /> Dados do proponente</h3>
            <dl className="analise-convenio-dados">
              {[...resumo, ['Tipo', convenio.tipo], ['E-mail', convenio.email || '—'], ['Telefone', convenio.telefone],
                ['Endereço', convenio.endereco], ['Área de atuação', convenio.area], ['Processo', convenio.processo || '—'],
                ['Vigência', convenio.inicio === '—' ? 'Não definida' : `${convenio.inicio} a ${convenio.vencimento}`],
              ].map(([rotulo, valor]) => <div key={rotulo}><dt>{rotulo}</dt><dd>{valor}</dd></div>)}
            </dl>
          </section>

          <section className="analise-convenio-cartao" aria-labelledby="documentos-convenio-titulo">
            <h3 id="documentos-convenio-titulo"><FileText size={18} aria-hidden="true" /> Documentos anexados</h3>
            {!convenio.documentos.length && <p className="text-secondary mb-0">Nenhum documento anexado.</p>}
            {erroAnexo && <p className="analise-convenio-erro" role="alert">{erroAnexo}</p>}
            {carregandoAnexo && <p role="status">Carregando anexo…</p>}
            <ul className="analise-convenio-documentos">
              {convenio.documentos.map((documento) => <li key={documento.id}>
                <FileText size={16} className="analise-convenio-documento-icone" aria-hidden="true" />
                <button type="button" disabled={carregandoAnexo} onClick={() => abrirAnexo(documento)}>
                  <strong>{nomesDocumentos[documento.tipo] || documento.nome}</strong>
                  <span>Enviado em {dataBr(documento.enviado_em)} · Visualizar arquivo</span>
                </button>
              </li>)}
            </ul>
          </section>
        </div>

        {anexo && <section className="analise-convenio-cartao mt-3" aria-label="Prévia do anexo">
          <h3>{nomesDocumentos[anexo.tipo] || anexo.nome}</h3>
          {anexo.pdf ? <iframe src={anexo.url} title={anexo.nome} className="analise-convenio-previa" />
            : <img src={anexo.url} alt={nomesDocumentos[anexo.tipo] || anexo.nome} className="img-fluid" />}
          <div className="d-flex gap-2 flex-wrap mt-2">
            <Button tipo="botao-acao-contorno" href={anexo.url} download={anexo.nome}>Baixar arquivo</Button>
            <Button tipo="botao-acao-contorno" onClick={fecharAnexo}>Fechar prévia</Button>
          </div>
        </section>}

        <section className="analise-convenio-cartao mt-3" aria-label="Histórico do convênio">
          <h3>Histórico do convênio</h3>
          {!convenio.historico.length ? <p className="text-secondary mb-0">Nenhum evento registrado.</p> :
            <ul className="list-unstyled mb-0 d-grid gap-2">{convenio.historico.map((evento) => <li key={evento.id}>
              <strong>{nomesAcoes[evento.acao] ?? evento.acao}</strong> · {dataBr(evento.registrado_em)}
              {evento.itens_pendencia?.length > 0 && <ul>{evento.itens_pendencia.map((item) => <li key={item}>{item}</li>)}</ul>}
              {evento.parecer && <p className="mb-0">{evento.parecer}</p>}
            </li>)}</ul>}
        </section>

        {convenio.podeDecidir && <section className="analise-convenio-decisoes" aria-labelledby="decisao-diretor-titulo">
          <h3 id="decisao-diretor-titulo">Decisão do diretor</h3>
          {!decisao && <div className="analise-convenio-decisoes-grid">
            {[
              ['aprovar', 'Aprovar proposta', 'Homologa o convênio por cinco anos.', CheckCircle2],
              ['reprovar', 'Reprovar proposta', 'Registra a recusa com justificativa.', XCircle],
              ['devolver', 'Devolver para ajustes', 'Solicita correções antes de uma nova análise.', RotateCcw],
            ].map(([tipo, rotulo, descricao, Icone]) => <div key={tipo} className={`analise-convenio-decisao analise-convenio-${tipo}`}>
              <div className="analise-convenio-decisao-titulo">
                <span className="analise-convenio-decisao-icone"><Icone size={18} aria-hidden="true" /></span><h4>{rotulo}</h4>
              </div>
              <p className="analise-convenio-decisao-descricao">{descricao}</p>
              <button type="button" onClick={() => escolher(tipo)}>{rotulo}</button>
            </div>)}
          </div>}

          {erro && <p className="analise-convenio-erro" role="alert">{erro}</p>}
          {decisao && decisao !== 'devolver' && <section className="analise-convenio-cartao analise-convenio-form-decisao">
            {decisao === 'aprovar' ? <p>Confirme a homologação de <strong>{convenio.razaoSocial}</strong>. A vigência será calculada pelo sistema.</p> :
              <label>Motivo obrigatório<textarea rows={4} maxLength={2000} value={observacoes} disabled={salvando}
                onChange={(evento) => setObservacoes(evento.target.value)} /></label>}
            <div className="analise-convenio-acoes">
              <button type="button" className={decisao === 'aprovar' ? 'botao-sage-verde' : 'analise-botao-perigo'}
                disabled={salvando} onClick={() => registrar(decisao, { observacoes: observacoes.trim() })}>
                {salvando ? 'Registrando…' : decisao === 'aprovar' ? 'Confirmar homologação' : 'Confirmar reprovação'}
              </button>
              <button type="button" className="analise-botao-neutro" disabled={salvando} onClick={() => escolher(null)}>Cancelar</button>
            </div>
          </section>}
          {decisao === 'devolver' && <DevolucaoParaAjustes resumo={resumo} status={convenio.status} opcoes={opcoes}
            email={convenio.email} responsavel={convenio.representante} referencia="Proposta de convênio"
            ocupado={salvando} aoCancelar={() => escolher(null)} aoConfirmar={(dados) => registrar('devolver', dados)} />}
        </section>}
      </Modal.Body>
      <Modal.Footer><Button tipo="botao-acao-contorno" disabled={salvando} onClick={aoFechar}>Fechar</Button></Modal.Footer>
    </Modal>
  );
}
