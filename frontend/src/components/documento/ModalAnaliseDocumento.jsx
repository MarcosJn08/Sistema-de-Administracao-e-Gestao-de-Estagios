import { useEffect, useState } from 'react';
import { Alert, Form, Modal } from 'react-bootstrap';
import { CheckCircle2, Clock3, Download, ExternalLink, FileText, Maximize2 } from 'lucide-react';
import Button from '../Button/Button.jsx';
import DestinatarioAssinatura from './DestinatarioAssinatura.jsx';
import StatusBadge from '../StatusBadge.jsx';
import SecretariaFicha from './SecretariaFicha.jsx';
import { rotuloSituacaoDocumento } from '../../hooks/useDocumentosDiretor.js';
import api from '../../services/api.js';
import { buscarStatusAssinaturas, iniciarAssinaturaDocuSign } from '../../utils/gestaoAluno.js';
import './ModalAnaliseDocumento.css';

const destinatariosPorTipo = {
  TCE: ['aluno', 'empresa', 'orientador'],
  PLANO_ATIVIDADES: ['aluno', 'empresa', 'orientador'],
  RELATORIO_ESTAGIO: ['aluno', 'orientador'],
  AVALIACAO_EMPRESA: ['empresa', 'aluno'],
  CONTROLE_FREQUENCIA: ['empresa', 'aluno'],
};
const rotulosDestinatarios = { aluno: 'Aluno', empresa: 'Empresa', orientador: 'Professor orientador' };

function HistoricoDocumento({ caminho }) {
  const [historico, setHistorico] = useState(null);

  useEffect(() => {
    const controller = new AbortController();
    api.get(caminho, { signal: controller.signal })
      .then(({ data }) => {
        if (!controller.signal.aborted) setHistorico({ revisoes: data.data.data });
      })
      .catch((erro) => {
        if (!controller.signal.aborted) setHistorico({ erro: erro.message });
      });
    return () => controller.abort();
  }, [caminho]);

  return (
    <section className="analise-documento-cartao" aria-labelledby="historico-documento-titulo">
      <h3 id="historico-documento-titulo">Histórico de revisões</h3>
      {!historico && <p role="status" className="mb-0">Carregando histórico…</p>}
      {historico?.erro && <Alert variant="danger" className="mb-0">{historico.erro}</Alert>}
      {historico?.revisoes?.length === 0 && <p className="mb-0">Nenhuma revisão registrada.</p>}
      {historico?.revisoes?.length > 0 && <ol className="analise-documento-historico">
        {historico.revisoes.map((revisao) => <li key={revisao.id}>
          <div><strong>{rotuloSituacaoDocumento(revisao.status)}</strong><span>{new Date(revisao.created_at).toLocaleDateString('pt-BR')}</span></div>
          {revisao.observacoes && <p>{revisao.observacoes}</p>}
        </li>)}
      </ol>}
    </section>
  );
}

export default function ModalAnaliseDocumento({ documento, aoFechar, aoAvaliar, aoRecarregar }) {
  const [observacoes, setObservacoes] = useState('');
  const [erro, setErro] = useState('');
  const [decisao, setDecisao] = useState('aprovar');
  const [ocupado, setOcupado] = useState(false);
  const [versaoArquivo, setVersaoArquivo] = useState(0);
  const [previa, setPrevia] = useState(null);
  const [infoAssinaturas, setInfoAssinaturas] = useState(null);
  const [assinandoDocuSign, setAssinandoDocuSign] = useState(false);
  const [erroDocuSign, setErroDocuSign] = useState('');
  const [pdfExpandido, setPdfExpandido] = useState(false);
  const ficha = documento.estagioId == null && documento.tipo === 'FICHA_MATRICULA';
  const pdfDirecao = ficha && (documento.temArquivoDirecao || versaoArquivo > 0);
  const urlArquivo = pdfDirecao ? `${documento.download}?direcao=1` : documento.download;
  const temArquivo = documento.temArquivo || pdfDirecao;
  const nomeArquivo = ficha ? `ficha-matricula-${documento.id}.pdf` : `documento-${documento.id}.pdf`;
  const pdf = previa && previa.caminho === urlArquivo && previa.versao === versaoArquivo ? previa : null;
  const devolvendo = decisao === 'devolver';
  const rejeitando = decisao === 'rejeitar';
  const exigeJustificativa = devolvendo || rejeitando;
  const destinatarios = devolvendo && documento.estagioId != null ? destinatariosPorTipo[documento.tipo] : undefined;

  useEffect(() => {
    if (!documento?.id) return;
    let ativo = true;
    buscarStatusAssinaturas(documento.id)
      .then((dados) => { if (ativo && dados) setInfoAssinaturas(dados); })
      .catch(() => {});
    return () => { ativo = false; };
  }, [documento?.id, versaoArquivo]);

  useEffect(() => {
    if (!temArquivo) return;
    const controller = new AbortController();
    let url;
    api.get(urlArquivo, { responseType: 'blob', signal: controller.signal })
      .then(({ data }) => {
        if (controller.signal.aborted) return;
        url = URL.createObjectURL(data);
        setPrevia({ caminho: urlArquivo, versao: versaoArquivo, url });
      })
      .catch((erro) => {
        if (!controller.signal.aborted) setPrevia({ caminho: urlArquivo, versao: versaoArquivo, erro: erro.message });
      });
    return () => {
      controller.abort();
      if (url) URL.revokeObjectURL(url);
    };
  }, [temArquivo, urlArquivo, versaoArquivo]);

  function atualizarPrevia() {
    setVersaoArquivo((versao) => versao + 1);
  }

  function atualizarFicha({ arquivoAlterado = false } = {}) {
    if (arquivoAlterado) atualizarPrevia();
    aoRecarregar();
  }

  async function executar(acao) {
    if (ocupado) return;
    setOcupado(true);
    setErro('');
    try {
      await acao();
    } catch (erro) {
      setErro(Object.values(erro.errors || {}).flat().join(' ') || erro.message);
    } finally {
      setOcupado(false);
    }
  }

  function avaliar(evento) {
    evento.preventDefault();
    const campos = new FormData(evento.currentTarget);
    return executar(async () => {
      await aoAvaliar(documento, {
        tipo: decisao,
        motivo: observacoes,
        destinatario: campos.get('destinatario') ?? undefined,
        prazo: campos.get('prazo') || undefined,
      });
      aoFechar();
    });
  }

  function atualizarPdf(evento) {
    evento.preventDefault();
    const formulario = evento.currentTarget;
    return executar(async () => {
      await api.post(`/estagios/${documento.estagioId}/documentos/${documento.id}/arquivo-direcao`, new FormData(formulario));
      atualizarPrevia();
      formulario.reset();
    });
  }

  function escolherDecisao(tipo) {
    setDecisao(tipo);
    setErro('');
  }

  return (
    <>
    <Modal show onHide={ocupado ? undefined : aoFechar} centered scrollable size="xl" className="modal-analise-documento" aria-labelledby="analise-documento-titulo">
      <Modal.Header closeButton={!ocupado} closeLabel="Fechar">
        <Modal.Title as="h2" id="analise-documento-titulo">{documento.podeAvaliar ? 'Análise de documento' : 'Visualização de documento'}</Modal.Title>
      </Modal.Header>
      <Modal.Body>
        <div className="analise-documento-grid">
          <section className="analise-documento-previa" aria-label="Prévia do documento">
            {temArquivo && pdf?.url ? <>
              <div className="analise-documento-arquivo-barra"><FileText size={18} aria-hidden="true" /><span>{nomeArquivo}</span></div>
              <iframe src={pdf.url} title={`PDF: ${documento.nome} de ${documento.aluno}`} />
              <div className="analise-documento-arquivo-acoes">
                <button
                  type="button"
                  className="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1"
                  onClick={() => setPdfExpandido(true)}
                >
                  <Maximize2 size={14} aria-hidden="true" /> Expandir em tela cheia
                </button>
                <a href={pdf.url} target="_blank" rel="noopener noreferrer">Abrir em nova aba <ExternalLink size={14} aria-hidden="true" /></a>
                <a href={pdf.url} download={nomeArquivo}>Baixar PDF <Download size={14} aria-hidden="true" /></a>
              </div>
            </> : <div className="analise-documento-arquivo">
              <span className="analise-documento-arquivo-icone"><FileText size={42} strokeWidth={1.25} aria-hidden="true" /></span>
              {temArquivo ? (
                pdf?.erro ? <Alert variant="danger" className="mb-0">{pdf.erro}</Alert> : <p role="status">Carregando PDF…</p>
              ) : <p>O arquivo ainda não está disponível.</p>}
            </div>}
          </section>
          <div className="analise-documento-lateral">
            <section className="analise-documento-cartao" aria-labelledby="solicitacao-documento-titulo">
              <div className="analise-documento-cartao-topo">
                <h3 id="solicitacao-documento-titulo">Dados da solicitação</h3>
                <StatusBadge status={documento.status} variante={documento.status === 'Expirado' ? 'vermelho' : undefined} />
              </div>
              <dl>{[
                ['Aluno', documento.aluno], ['Matrícula', documento.matricula], ['Empresa', documento.empresa],
                ['Tipo', documento.nome], ['Data de envio', documento.data],
                ['Justificativa', documento.justificativa], ['Observações', documento.descricao],
              ].filter(([, valor]) => valor).map(([rotulo, valor]) => <div key={rotulo}><dt>{rotulo}</dt><dd>{valor}</dd></div>)}</dl>
            </section>
            {infoAssinaturas && (
              <section className="analise-documento-cartao" aria-labelledby="assinaturas-documento-titulo">
                <div className="analise-documento-cartao-topo">
                  <h3 id="assinaturas-documento-titulo">Assinaturas Digitais</h3>
                  {infoAssinaturas.todas_assinadas ? (
                    <span className="badge bg-success">Concluídas</span>
                  ) : (
                    <span className="badge bg-warning text-dark">Pendentes</span>
                  )}
                </div>

                <div className="d-flex flex-column gap-2 my-2">
                  {[
                    { chave: 'aluno', rotulo: 'Estudante' },
                    { chave: 'empresa', rotulo: 'Empresa Concedente' },
                    { chave: 'ifnmg', rotulo: 'IFNMG' },
                  ].filter(({ chave }) => !infoAssinaturas.partes_requeridas || infoAssinaturas.partes_requeridas.includes(chave))
                   .map(({ chave, rotulo }) => {
                    const ass = infoAssinaturas.assinaturas?.[chave];
                    const assinado = Boolean(ass?.assinado);
                    const Icone = assinado ? CheckCircle2 : Clock3;
                    return (
                      <div key={chave} className="p-2 border rounded bg-light d-flex align-items-center justify-content-between analise-documento-assinatura">
                        <div>
                          <strong>{rotulo}{ass?.sua_assinatura ? ' (Você)' : ''}</strong>
                          <DestinatarioAssinatura assinatura={ass} className="text-muted analise-documento-assinatura-data" />
                          {assinado && ass.assinado_em && (
                            <div className="text-muted analise-documento-assinatura-data">
                              {new Date(ass.assinado_em).toLocaleDateString('pt-BR')}
                            </div>
                          )}
                        </div>
                        <span className={`badge ${assinado ? 'bg-success' : 'bg-warning text-dark'} d-inline-flex align-items-center gap-1`}>
                          <Icone size={12} />
                          {assinado ? 'Assinado' : 'Pendente'}
                        </span>
                      </div>
                    );
                  })}
                </div>

                {infoAssinaturas.motivo_assinatura_indisponivel && !infoAssinaturas.assinaturas?.ifnmg?.assinado && <p className="small text-muted mt-2">{infoAssinaturas.motivo_assinatura_indisponivel}</p>}
                {erroDocuSign && <Alert variant="danger" className="py-1 px-2 small mb-2">{erroDocuSign}</Alert>}

                {!infoAssinaturas.assinaturas?.ifnmg?.assinado ? (
                  temArquivo ? (
                    <button
                      type="button"
                      className="btn btn-primary w-100 d-inline-flex align-items-center justify-content-center gap-2 fw-semibold mt-2"
                      disabled={assinandoDocuSign || ocupado || infoAssinaturas.pode_assinar === false}
                      style={{ backgroundColor: '#1e3a8a', borderColor: '#1e3a8a' }}
                      onClick={async () => {
                        setAssinandoDocuSign(true);
                        setErroDocuSign('');
                        try {
                          const sessao = await iniciarAssinaturaDocuSign(documento.id, window.location.href);
                          if (sessao?.signing_url) {
                            window.location.href = sessao.signing_url;
                          }
                        } catch (err) {
                          setErroDocuSign(err.message || 'Erro ao conectar com DocuSign.');
                          setAssinandoDocuSign(false);
                        }
                      }}
                    >
                      <ExternalLink size={16} />
                      {assinandoDocuSign ? 'Conectando DocuSign…' : 'Assinar com DocuSign'}
                    </button>
                  ) : (
                    <p className="text-muted small mb-0 mt-2">Nenhum arquivo enviado ainda.</p>
                  )
                ) : (
                  <p className="text-success small mb-0 mt-2 fw-semibold">
                    ✓ A assinatura institucional já foi confirmada para este documento.
                  </p>
                )}
              </section>
            )}
            {ficha && <SecretariaFicha ficha={documento} temArquivoDirecao={pdfDirecao} ocupado={ocupado}
              aoAlterarOcupacao={setOcupado} aoAtualizar={atualizarFicha} />}
            {documento.podeAvaliar && <section className="analise-documento-cartao" aria-labelledby="avaliacao-documento-titulo" aria-busy={ocupado}>
              <h3 id="avaliacao-documento-titulo">Avaliação do documento</h3>
              {erro && <Alert variant="danger" role="alert">{erro}</Alert>}
              <Form onSubmit={avaliar}>
                {rejeitando && <p className="small">O envio será encerrado e o documento não poderá ser reenviado.</p>}
                <Form.Group controlId="observacoes-documento">
                  <Form.Label>{exigeJustificativa ? 'Justificativa obrigatória (mínimo de 10 caracteres)' : 'Observações (opcional)'}</Form.Label>
                  <Form.Control as="textarea" rows={4} maxLength={2000} minLength={exigeJustificativa ? 10 : undefined}
                    required={exigeJustificativa} disabled={ocupado}
                    value={observacoes} onChange={(evento) => { setObservacoes(evento.target.value); setErro(''); }} />
                </Form.Group>
                {destinatarios && <Form.Group controlId="destinatario-devolucao" className="mt-2">
                  <Form.Label>Devolver para</Form.Label>
                  <Form.Select name="destinatario" disabled={ocupado}>
                    {destinatarios.map((destinatario) => (
                      <option key={destinatario} value={destinatario}>{rotulosDestinatarios[destinatario]}</option>
                    ))}
                  </Form.Select>
                </Form.Group>}
                {devolvendo && <Form.Group controlId="prazo-devolucao" className="mt-2">
                  <Form.Label>Prazo para reenvio (opcional)</Form.Label>
                  <Form.Control name="prazo" type="date" disabled={ocupado} />
                </Form.Group>}
                <div className="analise-documento-decisoes">
                  <button type="submit" className="analise-documento-aprovar" disabled={ocupado}>
                    {devolvendo ? 'Confirmar devolução' : rejeitando ? 'Confirmar rejeição' : 'Aprovar'}
                  </button>
                  {exigeJustificativa ? (
                    <button type="button" className="analise-documento-corrigir" onClick={() => escolherDecisao('aprovar')} disabled={ocupado}>Cancelar</button>
                  ) : <>
                    <button type="button" className="analise-documento-corrigir" onClick={() => escolherDecisao('devolver')} disabled={ocupado}>Devolver com ajustes</button>
                    <button type="button" className="analise-documento-corrigir" onClick={() => escolherDecisao('rejeitar')} disabled={ocupado}>Rejeitar definitivamente</button>
                  </>}
                </div>
              </Form>
              {documento.estagioId != null && <Form className="mt-3" onSubmit={atualizarPdf}>
                <Form.Group controlId="arquivo-revisado">
                  <Form.Label>Atualizar PDF (até 10 MB)</Form.Label>
                  <Form.Control name="arquivo" type="file" accept="application/pdf,.pdf" required disabled={ocupado} />
                </Form.Group>
                <button className="btn btn-outline-success mt-2" type="submit" disabled={ocupado}>Enviar PDF</button>
              </Form>}
            </section>}
            {documento.historico && <HistoricoDocumento caminho={documento.historico} />}
          </div>
        </div>
      </Modal.Body>
      <Modal.Footer><Button tipo="botao-acao-contorno" onClick={aoFechar} disabled={ocupado}>Fechar</Button></Modal.Footer>
    </Modal>

    {pdfExpandido && pdf?.url && (
      <Modal show onHide={() => setPdfExpandido(false)} fullscreen centered className="modal-pdf-expandido">
        <Modal.Header closeButton>
          <div className="d-flex align-items-center justify-content-between w-100 pe-3">
            <Modal.Title as="h5" className="mb-0 d-flex align-items-center gap-2">
              <FileText size={20} className="text-primary" />
              {documento.nome} — {documento.aluno}
            </Modal.Title>
            <div className="d-flex align-items-center gap-2">
              <a href={pdf.url} target="_blank" rel="noopener noreferrer" className="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1">
                <ExternalLink size={14} /> Abrir em nova aba
              </a>
              <a href={pdf.url} download={nomeArquivo} className="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1">
                <Download size={14} /> Baixar PDF
              </a>
            </div>
          </div>
        </Modal.Header>
        <Modal.Body className="p-0" style={{ height: 'calc(100vh - 120px)' }}>
          <iframe src={pdf.url} title={`PDF tela cheia: ${documento.nome}`} className="w-100 h-100 border-0" />
        </Modal.Body>
      </Modal>
    )}
  </>
  );
}
