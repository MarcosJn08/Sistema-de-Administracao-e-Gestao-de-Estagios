import { useEffect, useRef, useState } from 'react';
import { Modal } from 'react-bootstrap';
import { Building2, CheckCircle2, Download, Eye, FileText, RotateCcw, Upload, XCircle } from 'lucide-react';
import StatusBadge from '../StatusBadge.jsx';
import Button from '../Button/Button.jsx';
import { dataBr, mensagemApi } from '../../services/vagas.js';
import { nomesAcoes, nomesDocumentos, obterAnexoConvenio } from '../../services/convenios.js';
import './ModalAnaliseConvenio.css';

const tiposDirecao = [
  ['solicitacao_direcao', 'Ficha cadastral ou convênio revisado'],
  ['salubridade_direcao', 'Termo de salubridade revisado'],
];

export default function ModalAnaliseConvenio({ convenio, aoDecidir, aoAnexar, aoFechar }) {
  const [decisao, setDecisao] = useState(null);
  const [observacoes, setObservacoes] = useState('');
  const [anexo, setAnexo] = useState(null);
  const [carregandoAnexo, setCarregandoAnexo] = useState(false);
  const [erroAnexo, setErroAnexo] = useState('');
  const [erro, setErro] = useState('');
  const [salvando, setSalvando] = useState(false);
  const [arquivosDirecao, setArquivosDirecao] = useState({});
  const [anexando, setAnexando] = useState('');
  const [mensagemAnexo, setMensagemAnexo] = useState('');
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

  async function baixarAnexo(documento) {
    try {
      setErroAnexo('');
      const blob = await obterAnexoConvenio(convenio.id, documento.id);
      const url = URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url;
      link.download = documento.nome;
      link.click();
      window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (error) {
      setErroAnexo(mensagemApi(error));
    }
  }

  async function enviarAnexo(evento, tipo) {
    evento.preventDefault();
    if (!arquivosDirecao[tipo] || anexando) return;
    const formulario = evento.currentTarget;
    setAnexando(tipo);
    setErroAnexo('');
    try {
      const resposta = await aoAnexar(tipo, arquivosDirecao[tipo]);
      setMensagemAnexo(resposta.message || 'Documento anexado.');
      setArquivosDirecao((atuais) => ({ ...atuais, [tipo]: null }));
      formulario.reset();
    } catch (error) {
      setErroAnexo(mensagemApi(error));
    } finally {
      setAnexando('');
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
    if (tipo === 'aprovar' && !podeHomologar) {
      setErro('Anexe os dois documentos revisados antes de homologar.');
      return;
    }
    if (['reprovar', 'devolver'].includes(tipo) && !observacoes.trim()) {
      setErro(tipo === 'devolver' ? 'Descreva o que deve ser corrigido.' : 'Informe o motivo da reprovação.');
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

  const ultimaSubmissao = convenio.historico.find((evento) => ['cadastro', 'reenvio'].includes(evento.acao))?.id ?? 0;
  const tiposEnviados = convenio.historico.filter((evento) => evento.acao === 'anexo_direcao' && evento.id > ultimaSubmissao)
    .map((evento) => evento.dados?.tipo);
  const podeHomologar = tiposDirecao.every(([tipo]) => tiposEnviados.includes(tipo));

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
      <Modal.Body className={anexo ? 'com-previa' : 'sem-previa'}>
        <div className="analise-convenio-grid">
          <section className="analise-convenio-cartao" aria-labelledby="dados-proponente-titulo">
            <h3 id="dados-proponente-titulo"><Building2 size={18} aria-hidden="true" /> Dados do proponente</h3>
            <dl className="analise-convenio-dados">
              {[[ 'Razão social / nome', convenio.razaoSocial ], [ 'CNPJ/CPF', convenio.documento ],
                [ 'Representante legal', convenio.representante ], [ 'Submetido em', convenio.submetidoEm ],
                ['Tipo', convenio.tipo], ['E-mail', convenio.email || '—'], ['Telefone', convenio.telefone],
                ['Endereço', convenio.endereco], ['Área de atuação', convenio.area], ['Processo', convenio.processo || '—'],
                ['Vigência', convenio.inicio === '—' ? 'Não definida' : `${convenio.inicio} a ${convenio.vencimento}`],
              ].map(([rotulo, valor]) => <div key={rotulo}><dt>{rotulo}</dt><dd>{valor}</dd></div>)}
            </dl>
          </section>

          <section className="analise-convenio-cartao" aria-labelledby="documentos-convenio-titulo">
            <h3 id="documentos-convenio-titulo"><FileText size={18} aria-hidden="true" /> Documentos anexados</h3>
            {!convenio.documentos.length && <p className="text-secondary mb-0">Nenhum documento anexado.</p>}
            {erroAnexo && <p className="analise-convenio-erro" role="alert">{erroAnexo}</p>}
            {mensagemAnexo && <p className="text-success" role="status">{mensagemAnexo}</p>}
            {carregandoAnexo && <p role="status">Carregando anexo…</p>}
            <ul className="analise-convenio-documentos">
              {convenio.documentos.map((documento) => <li key={documento.id}>
                <FileText size={16} className="analise-convenio-documento-icone" aria-hidden="true" />
                <div className="analise-convenio-arquivo-info"><strong>{nomesDocumentos[documento.tipo] || documento.nome}</strong>
                  <span>Enviado em {dataBr(documento.enviado_em)}</span></div>
                <div className="analise-convenio-arquivo-acoes">
                  <button type="button" disabled={carregandoAnexo} onClick={() => abrirAnexo(documento)}><Eye size={15} /> Visualizar</button>
                  <button type="button" onClick={() => baixarAnexo(documento)}><Download size={15} /> Baixar</button>
                </div>
              </li>)}
            </ul>
            {convenio.podeDecidir && <div className="analise-convenio-uploads">
              <p>Envie os dois documentos revisados para liberar a homologação.</p>
              {tiposDirecao.map(([tipo, titulo]) => <form key={tipo} className="analise-convenio-upload" onSubmit={(evento) => enviarAnexo(evento, tipo)}>
                <label htmlFor={`anexo-${tipo}`}>{titulo} {tiposEnviados.includes(tipo) ? '· Enviado' : '· Pendente'}</label>
                <input id={`anexo-${tipo}`} type="file" accept=".pdf,application/pdf" onChange={(evento) => setArquivosDirecao((atuais) => ({ ...atuais, [tipo]: evento.target.files?.[0] || null }))} />
                <button type="submit" disabled={!arquivosDirecao[tipo] || Boolean(anexando)}><Upload size={15} /> {anexando === tipo ? 'Enviando…' : 'Enviar PDF'}</button>
              </form>)}
            </div>}
          </section>
        </div>

        {anexo && <section className="analise-convenio-cartao analise-convenio-area-previa" aria-label="Prévia do anexo">
          <h3>{nomesDocumentos[anexo.tipo] || anexo.nome}</h3>
            {anexo.pdf ? <iframe src={anexo.url} title={anexo.nome} className="analise-convenio-previa" />
              : <img src={anexo.url} alt={nomesDocumentos[anexo.tipo] || anexo.nome} className="img-fluid" />}
            <div className="d-flex gap-2 flex-wrap mt-2">
              <Button tipo="botao-acao-contorno" href={anexo.url} download={anexo.nome}>Baixar arquivo</Button>
              <Button tipo="botao-acao-contorno" onClick={fecharAnexo}>Fechar prévia</Button>
            </div>
        </section>}

        <section className="analise-convenio-cartao analise-convenio-historico-card" aria-label="Histórico do convênio">
          <h3>Histórico do convênio</h3>
          {!convenio.historico.length ? <p className="text-secondary mb-0">Nenhum evento registrado.</p> :
            <ul className="analise-convenio-historico">{convenio.historico.map((evento) => <li key={evento.id}>
              <strong>{nomesAcoes[evento.acao] ?? evento.acao}</strong><span>{dataBr(evento.registrado_em)}</span>
              {evento.itens_pendencia?.length > 0 && <ul>{evento.itens_pendencia.map((item) => <li key={item}>{item}</li>)}</ul>}
              {evento.parecer && <p className="mb-0">{evento.parecer}</p>}
            </li>)}</ul>}
        </section>

        {convenio.podeDecidir && <section className="analise-convenio-decisoes" aria-labelledby="decisao-diretor-titulo">
          <h3 id="decisao-diretor-titulo">Decisão do diretor</h3>
          {!decisao && <div className="analise-convenio-decisoes-grid">
            {[
              ['aprovar', 'Aprovar proposta', CheckCircle2],
              ['devolver', 'Solicitar correção', RotateCcw],
              ['reprovar', 'Rejeitar proposta', XCircle],
            ].map(([tipo, rotulo, Icone]) => <button key={tipo} type="button" className={`analise-convenio-botao-${tipo}`}
              disabled={tipo === 'aprovar' && !podeHomologar}
              title={tipo === 'aprovar' && !podeHomologar ? 'Envie os dois documentos revisados antes de aprovar' : undefined}
              onClick={() => escolher(tipo)}><Icone size={17} /> {rotulo}</button>)}
          </div>}

          {!podeHomologar && <p className="analise-convenio-aviso">A homologação fica disponível após o envio da ficha ou convênio revisado e do termo de salubridade revisado.</p>}

          {erro && <p className="analise-convenio-erro" role="alert">{erro}</p>}
          {decisao && <section className="analise-convenio-cartao analise-convenio-form-decisao">
            {decisao === 'aprovar' ? <p>Confirme a homologação de <strong>{convenio.razaoSocial}</strong>. A vigência será calculada pelo sistema.</p> :
              <label>{decisao === 'devolver' ? 'O que a empresa deve corrigir?' : 'Motivo da rejeição'}<textarea rows={4} maxLength={2000} value={observacoes} disabled={salvando}
                onChange={(evento) => setObservacoes(evento.target.value)} /></label>}
            <div className="analise-convenio-acoes">
              <button type="button" className={decisao === 'aprovar' ? 'botao-sage-verde' : decisao === 'devolver' ? 'analise-botao-correcao' : 'analise-botao-perigo'}
                disabled={salvando} onClick={() => registrar(decisao, { observacoes: observacoes.trim() })}>
                {salvando ? 'Registrando…' : decisao === 'aprovar' ? 'Confirmar homologação' : decisao === 'devolver' ? 'Enviar solicitação de correção' : 'Confirmar reprovação'}
              </button>
              <button type="button" className="analise-botao-neutro" disabled={salvando} onClick={() => escolher(null)}>Cancelar</button>
            </div>
          </section>}
        </section>}
      </Modal.Body>
      <Modal.Footer><Button tipo="botao-acao-contorno" disabled={salvando} onClick={aoFechar}>Fechar</Button></Modal.Footer>
    </Modal>
  );
}
