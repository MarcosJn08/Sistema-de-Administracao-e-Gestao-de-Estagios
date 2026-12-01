import { useEffect, useState } from 'react';
import { Alert, Modal } from 'react-bootstrap';
import { CheckCircle2, Clock3, ExternalLink } from 'lucide-react';
import CardDocumentos from '../aluno/CardDocumentos.jsx';
import DestinatarioAssinatura from './DestinatarioAssinatura.jsx';
import ToastAlerta from '../ToastAlerta.jsx';
import api from '../../services/api.js';
import useAuth from '../../hooks/useAuth.js';
import { buscarStatusAssinaturas, iniciarAssinaturaDocuSign } from '../../utils/gestaoAluno.js';

const status = {
  AGUARDANDO_ORIENTADOR: 'Aguardando análise do orientador',
  EM_ANALISE: 'Enviado ao diretor · Em análise',
  DEFERIDO: 'Concluído',
  NECESSITA_AJUSTES: 'Devolvido para correção',
  REJEITADO: 'Rejeitado',
  PENDENTE: 'Pronto para envio',
  EXPIRADO: 'Expirado',
};

export default function DocumentosEstagio({ estagioId, outrosDocumentos = [], aoBaixarOutro, aoAtualizar, podeConcluir = false }) {
  const { user } = useAuth();
  const parteUsuario = user?.role === 'empresa' ? 'empresa' : ['professor', 'diretor'].includes(user?.role) ? 'ifnmg' : 'aluno';
  const rotuloParte = { aluno: 'estudante', empresa: 'empresa', ifnmg: 'IFNMG' }[parteUsuario];
  const base = `/estagios/${estagioId}`;
  const [lista, setLista] = useState([]);
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);
  const [anexo, setAnexo] = useState(null);
  const [editor, setEditor] = useState(null);
  const [previa, setPrevia] = useState('');
  const [previaItem, setPreviaItem] = useState(null);
  const [infoAssinaturasPrevia, setInfoAssinaturasPrevia] = useState(null);
  const [assinandoDocuSign, setAssinandoDocuSign] = useState(false);
  const [erroAssinatura, setErroAssinatura] = useState('');
  const [versao, setVersao] = useState(0);
  const [confirmacao, setConfirmacao] = useState(() => (
    typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('docusign') === 'success'
      ? { id: 'retorno-docusign', mensagem: 'Assinatura registrada com sucesso no DocuSign!' }
      : null
  ));
  const [podeFinalizar, setPodeFinalizar] = useState(false);

  useEffect(() => {
    const url = new URL(window.location.href);
    if (url.searchParams.get('docusign') === 'success') {
      url.searchParams.delete('docusign');
      window.history.replaceState(window.history.state, document.title, `${url.pathname}${url.search}${url.hash}`);
    }
  }, []);

  useEffect(() => {
    const controller = new AbortController();
    api.get(`${base}/catalogo-documentos`, { signal: controller.signal })
      .then(({ data }) => {
        setLista(data.data);
        setPodeFinalizar(['TCE', 'PLANO_ATIVIDADES', 'RELATORIO_ESTAGIO', 'AVALIACAO_ALUNO', 'AVALIACAO_EMPRESA', 'CONTROLE_FREQUENCIA']
          .every((tipo) => data.data.some((item) => item.tipo === tipo && item.documento?.status === 'DEFERIDO')));
      })
      .catch((error) => { if (!controller.signal.aborted) setErro(error.message); });
    return () => controller.abort();
  }, [base, versao]);

  useEffect(() => () => { if (previa) URL.revokeObjectURL(previa); }, [previa]);

  async function executar(acao) {
    setOcupado(true);
    setErro('');
    try {
      await acao();
    } catch (error) {
      setErro(Object.values(error.errors || {}).flat().join(' ') || error.message);
    } finally {
      setOcupado(false);
    }
  }

  const modelo = (item) => `${base}/modelos-documentos/${item.tipo}`;
  const atualizar = () => setVersao((atual) => atual + 1);

  async function abrirPdf(item, acao) {
    const url = item.documento
      ? `${base}/documentos/${item.documento.id}/download`
      : `${modelo(item)}?pdf=1`;
    const { data } = await api.get(url, { responseType: 'blob' });
    const objeto = URL.createObjectURL(data);
    if (acao !== 'baixar') {
      setInfoAssinaturasPrevia(null);
      setErroAssinatura('');
      setAssinandoDocuSign(false);
      setPrevia(objeto);
      setPreviaItem(item);
      if (item.documento?.id) {
        try {
          setInfoAssinaturasPrevia(await buscarStatusAssinaturas(item.documento.id));
        } catch (error) {
          setErroAssinatura(error.message || 'Não foi possível consultar as assinaturas.');
        }
      } else {
        setInfoAssinaturasPrevia(null);
      }
      return;
    }
    const link = document.createElement('a');
    link.href = objeto;
    link.download = `${item.tipo.toLowerCase()}.pdf`;
    link.click();
    setTimeout(() => URL.revokeObjectURL(objeto), 1000);
  }

  async function editar(item) {
    const { data } = await api.get(modelo(item));
    setEditor({ item, campos: data.data.filter((campo) => campo.editavel), alteracoes: {} });
  }

  async function salvar(evento) {
    evento.preventDefault();
    await executar(async () => {
      if (Object.keys(editor.alteracoes).length) {
        await api.patch(modelo(editor.item), { campos: editor.alteracoes });
      }
      setEditor(null);
      atualizar();
    });
  }

  const linhas = lista.map((item) => ({
    id: item.documento?.id ?? item.tipo,
    nome: item.nome,
    descricao: item.documento?.status === 'NECESSITA_AJUSTES' && item.documento.observacoes
      ? `O que corrigir: ${item.documento.observacoes}`
      : item.tipo === 'CONTROLE_FREQUENCIA' && !item.documento
        ? 'Disponível para envio à empresa após cumprir as horas do TCE.'
      : item.tipo === 'CONTROLE_FREQUENCIA' && item.etapa === 'empresa' && item.documento?.status === 'PENDENTE'
        ? 'A empresa deve baixar o controle, anexar seu PDF e encaminhar à direção.'
      : item.tipo === 'AVALIACAO_EMPRESA' && item.etapa === 'aluno' && item.documento?.status === 'PENDENTE'
        ? 'Baixe a avaliação da empresa, anexe seu PDF e depois encaminhe ao diretor.'
      : item.tipo === 'RELATORIO_ESTAGIO' && !item.editavel && !item.documento
        ? 'Preenchimento liberado quando as horas previstas no TCE forem cumpridas.'
        : item.tipo === 'AVALIACAO_ALUNO' && !item.editavel && !item.documento
          ? 'Preenchimento liberado quando as horas previstas no TCE forem cumpridas.'
          : item.documento?.observacoes || 'Documento vinculado ao estágio.',
    status: item.etapa === 'aluno' && item.documento?.status === 'PENDENTE' ? 'Aguardando aluno'
      : item.etapa === 'empresa' && item.documento?.status === 'PENDENTE' ? 'Aguardando empresa'
        : status[item.documento?.status] || 'Pendente de preenchimento',
    data: item.documento?.created_at && new Date(item.documento.created_at).toLocaleDateString('pt-BR'),
    acoes: ['Visualizar', 'Baixar PDF', 'Preencher campos', 'Anexar arquivo PDF', 'Encaminhar para análise'],
    acoesDesabilitadas: {
      'Visualizar': item.tipo === 'CONTROLE_FREQUENCIA' && !item.documento,
      'Baixar PDF': item.tipo === 'CONTROLE_FREQUENCIA' && !item.documento,
      'Preencher campos': !item.editavel || item.tipo === 'PLANO_ATIVIDADES' || (item.tipo === 'AVALIACAO_EMPRESA' && item.etapa === 'aluno'),
      'Anexar arquivo PDF': !item.editavel,
      'Encaminhar para análise': !item.editavel || !item.pode_encaminhar || !['PENDENTE', 'NECESSITA_AJUSTES'].includes(item.documento?.status) || !item.documento?.arquivo_nome,
    },
    item,
  }));

  function acionar(linha, acao) {
    if (ocupado) return;
    const { item } = linha;
    if (!item) return aoBaixarOutro?.(linha);
    executar(async () => {
      switch (acao) {
        case 'Preencher campos': await editar(item); break;
        case 'Anexar arquivo PDF': setAnexo(item); break;
        case 'Encaminhar para análise':
          await api.post(`${base}/documentos/${item.documento.id}/encaminhar`);
          atualizar();
          setConfirmacao({ id: Date.now(), mensagem: `${item.nome} encaminhado para análise.` });
          break;
        case 'Baixar PDF': await abrirPdf(item, 'baixar'); break;
        default: await abrirPdf(item, 'ver');
      }
    });
  }

  const documentoPreviaId = previaItem?.documento?.id;
  const partesPrevia = infoAssinaturasPrevia?.partes_requeridas ?? Object.keys(infoAssinaturasPrevia?.assinaturas ?? {});
  const participaDaAssinatura = partesPrevia.includes(parteUsuario);
  const assinaturaConfirmada = Boolean(infoAssinaturasPrevia?.assinaturas?.[parteUsuario]?.assinado);
  const podeAssinarPrevia = Boolean(documentoPreviaId && infoAssinaturasPrevia && participaDaAssinatura && !assinaturaConfirmada && infoAssinaturasPrevia.pode_assinar !== false);
  const orientacaoAssinatura = infoAssinaturasPrevia?.motivo_assinatura_indisponivel || (!documentoPreviaId
    ? 'Esta é uma prévia do modelo. Anexe o PDF do documento para habilitar a assinatura digital.'
    : !infoAssinaturasPrevia
      ? erroAssinatura ? 'Não foi possível consultar as assinaturas. Tente novamente.' : 'Consultando assinaturas…'
      : !participaDaAssinatura
        ? `A assinatura como ${rotuloParte} não é exigida neste documento.`
        : assinaturaConfirmada
          ? `Sua assinatura como ${rotuloParte} já foi confirmada para este documento.`
          : `Sua assinatura como ${rotuloParte} está pendente.`);

  async function assinarDocumento() {
    if (!podeAssinarPrevia || assinandoDocuSign || ocupado) return;
    setAssinandoDocuSign(true);
    setErroAssinatura('');
    try {
      const sessao = await iniciarAssinaturaDocuSign(documentoPreviaId, window.location.href);
      if (!sessao?.signing_url) throw new Error('Não foi possível obter o link de assinatura.');
      window.location.href = sessao.signing_url;
    } catch (error) {
      setErroAssinatura(error.message || 'Erro ao conectar com DocuSign.');
      setAssinandoDocuSign(false);
    }
  }

  return <>
    <ToastAlerta key={confirmacao?.id} mensagem={confirmacao?.mensagem} aoFechar={() => setConfirmacao(null)} />
    {erro && !editor && !anexo && <Alert variant="danger">{erro}</Alert>}
    <CardDocumentos titulo="Documentos do estágio" documentos={[...linhas, ...outrosDocumentos]}
      ocultarId
      exibirData acoesSomenteIcones aoClicarAcao={acionar} />
    {lista.some((item) => item.tipo === 'CONTROLE_FREQUENCIA' && item.pode_iniciar) &&
      <button type="button" className="btn btn-outline-success mb-3" disabled={ocupado} onClick={() => executar(async () => {
        await api.post(`${base}/controle-frequencia/enviar-empresa`);
        atualizar();
        setConfirmacao({ id: Date.now(), mensagem: 'Controle de frequência enviado à empresa.' });
      })}>Enviar controle de frequência à empresa</button>}
    {podeConcluir && podeFinalizar && <button type="button" className="btn btn-success mb-3" disabled={ocupado}
      onClick={() => executar(async () => {
        await api.patch(`${base}/status`, { status: 'CONCLUIDO' });
        setConfirmacao({ id: Date.now(), mensagem: 'Estágio concluído. Você já pode se candidatar a outras vagas.' });
        aoAtualizar?.();
      })}>Finalizar estágio</button>}
    {anexo && <Modal show onHide={() => setAnexo(null)} centered>
      <Modal.Header closeButton><Modal.Title>Anexar PDF</Modal.Title></Modal.Header>
      <Modal.Body>
        {erro && <Alert variant="danger">{erro}</Alert>}
        <form onSubmit={(evento) => {
          evento.preventDefault();
          const dados = new FormData(evento.currentTarget);
          dados.append('tipo', anexo.tipo);
          executar(async () => {
            await api.post(`${base}/documentos/arquivo`, dados);
            setAnexo(null);
            atualizar();
            setConfirmacao({ id: Date.now(), mensagem: `PDF de ${anexo.nome} salvo com sucesso. Use “Encaminhar para análise” para enviá-lo.` });
          });
        }}>
          <label className="d-block mb-3">{anexo.nome}
            <input name="arquivo" className="form-control" type="file" accept="application/pdf,.pdf" required />
          </label>
          <button type="submit" className="btn btn-success" disabled={ocupado}>Salvar arquivo</button>
        </form>
      </Modal.Body>
    </Modal>}
    {editor && <Modal show onHide={() => setEditor(null)} scrollable centered>
      <Modal.Header closeButton><Modal.Title>{editor.item.nome}</Modal.Title></Modal.Header>
      <Modal.Body>
        {erro && <Alert variant="danger">{erro}</Alert>}
        {editor.item.tipo === 'RELATORIO_ESTAGIO' && <p className="text-secondary">Preencha as seções do relatório. Você pode salvar e voltar para continuar depois; use “Visualizar” para conferir o PDF.</p>}
        <form id="campos-documento-estagio" onSubmit={salvar}>
          {!editor.campos.length && <p>Todos os campos disponíveis já estão preenchidos.</p>}
          {editor.campos.map((campo) => {
            const props = {
              value: editor.alteracoes[campo.rotulo] ?? campo.valor ?? '',
              onChange: (evento) => {
                const valor = evento.target.value;
                setEditor((atual) => ({ ...atual, alteracoes: { ...atual.alteracoes, [campo.rotulo]: valor } }));
              },
            };
            return <label className="d-block mb-3" key={campo.rotulo}>{campo.rotulo}
              {campo.opcoes.length ? <select className="form-select" {...props}>
                <option value="">Selecione</option>
                {campo.opcoes.map((opcao) => <option key={opcao}>{opcao}</option>)}
              </select> : campo.percentual ? <input className="form-control" type="number" min="0" max="100" {...props} />
                : <textarea className="form-control" rows={editor.item.tipo === 'RELATORIO_ESTAGIO' ? 8 : 2}
                  maxLength={editor.item.tipo === 'RELATORIO_ESTAGIO' ? 20000 : 2000} {...props} />}
            </label>;
          })}
        </form>
      </Modal.Body>
      <Modal.Footer><button className="btn btn-success" form="campos-documento-estagio" disabled={ocupado}>Salvar</button></Modal.Footer>
    </Modal>}
    <Modal show={Boolean(previa)} onHide={() => { setPrevia(''); setPreviaItem(null); setInfoAssinaturasPrevia(null); setErroAssinatura(''); }} size="xl" centered scrollable>
      <Modal.Header closeButton><Modal.Title>{previaItem?.nome || 'Visualizar documento'}</Modal.Title></Modal.Header>
      <Modal.Body>
        {previa && <iframe title="Documento de estágio em PDF" className="w-100 border-0" style={{ height: infoAssinaturasPrevia ? '58vh' : '70vh' }} src={previa} />}

        {erroAssinatura && <Alert variant="danger" role="alert" className="mt-3">{erroAssinatura}</Alert>}
        {infoAssinaturasPrevia && (
          <div className="mt-3 p-3 bg-light rounded border">
            <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
              <strong className="text-dark small">Assinaturas Digitais do Documento:</strong>
              {infoAssinaturasPrevia.todas_assinadas ? (
                <span className="badge bg-success">Assinaturas Concluídas</span>
              ) : (
                <span className="badge bg-warning text-dark">Assinaturas Pendentes</span>
              )}
            </div>
            <div className="row g-2 mb-3">
              {[
                { chave: 'aluno', rotulo: 'Estudante' },
                { chave: 'empresa', rotulo: 'Empresa' },
                { chave: 'ifnmg', rotulo: 'Direção / IFNMG' },
              ].filter(({ chave }) => infoAssinaturasPrevia.partes_requeridas?.includes(chave) ?? true).map(({ chave, rotulo }) => {
                const ass = infoAssinaturasPrevia.assinaturas?.[chave];
                const assinado = Boolean(ass?.assinado);
                const Icone = assinado ? CheckCircle2 : Clock3;
                return (
                  <div className="col-12 col-md-4" key={chave}>
                    <div className="p-2 border rounded bg-white small d-flex align-items-center justify-content-between">
                      <div>
                        <div className="fw-semibold">{rotulo}{ass?.sua_assinatura ? ' (Você)' : ''}</div>
                        <DestinatarioAssinatura assinatura={ass} />
                        {assinado && ass.assinado_em && (
                          <div className="text-muted" style={{ fontSize: '11px' }}>
                            {new Date(ass.assinado_em).toLocaleDateString('pt-BR')}
                          </div>
                        )}
                      </div>
                      <span className={`badge ${assinado ? 'bg-success' : 'bg-warning text-dark'} d-inline-flex align-items-center gap-1`}>
                        <Icone size={12} />
                        {assinado ? 'Assinado' : 'Pendente'}
                      </span>
                    </div>
                  </div>
                );
              })}
            </div>
          </div>
        )}
      </Modal.Body>
      <Modal.Footer className="justify-content-between gap-3">
        <p className="small text-secondary mb-0" role="status">{orientacaoAssinatura}</p>
        <div className="d-flex flex-wrap gap-2">
          {documentoPreviaId && erroAssinatura && !infoAssinaturasPrevia && <button
            type="button" className="btn btn-outline-secondary" disabled={ocupado}
            onClick={() => executar(async () => {
              setErroAssinatura('');
              try {
                setInfoAssinaturasPrevia(await buscarStatusAssinaturas(documentoPreviaId));
              } catch (error) {
                setErroAssinatura(error.message || 'Não foi possível consultar as assinaturas.');
              }
            })}>Tentar novamente</button>}
          <button type="button" className="btn btn-primary d-inline-flex align-items-center gap-2 fw-semibold"
            disabled={!podeAssinarPrevia || assinandoDocuSign || ocupado}
            onClick={assinarDocumento} aria-label={`Assinar com DocuSign ${previaItem?.nome || 'documento'}`}>
            <ExternalLink size={16} aria-hidden="true" />
            {assinandoDocuSign ? 'Conectando DocuSign…' : 'Assinar com DocuSign'}
          </button>
        </div>
      </Modal.Footer>
    </Modal>
  </>;
}
