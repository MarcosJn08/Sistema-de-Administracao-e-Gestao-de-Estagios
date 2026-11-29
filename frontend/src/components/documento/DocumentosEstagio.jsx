import { useEffect, useState } from 'react';
import { Alert, Modal } from 'react-bootstrap';
import CardDocumentos from '../aluno/CardDocumentos.jsx';
import ToastAlerta from '../ToastAlerta.jsx';
import api from '../../services/api.js';

const status = {
  AGUARDANDO_ORIENTADOR: 'Aguardando análise do orientador',
  EM_ANALISE: 'Enviado ao diretor · Em análise',
  DEFERIDO: 'Concluído',
  NECESSITA_AJUSTES: 'Devolvido para correção',
  PENDENTE: 'Pronto para envio',
  EXPIRADO: 'Expirado',
};

export default function DocumentosEstagio({ estagioId, outrosDocumentos = [], aoBaixarOutro }) {
  const base = `/estagios/${estagioId}`;
  const [lista, setLista] = useState([]);
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);
  const [anexo, setAnexo] = useState(null);
  const [editor, setEditor] = useState(null);
  const [previa, setPrevia] = useState('');
  const [versao, setVersao] = useState(0);
  const [confirmacao, setConfirmacao] = useState(null);

  useEffect(() => {
    const controller = new AbortController();
    api.get(`${base}/catalogo-documentos`, { signal: controller.signal })
      .then(({ data }) => setLista(data.data))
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
      setPrevia(objeto);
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
      : item.documento?.observacoes || 'Documento vinculado ao estágio.',
    status: item.etapa === 'aluno' && item.documento?.status === 'PENDENTE' ? 'Aguardando aluno'
      : item.etapa === 'empresa' && item.documento?.status === 'PENDENTE' ? 'Aguardando empresa'
        : status[item.documento?.status] || 'Pendente de preenchimento',
    data: item.documento?.created_at && new Date(item.documento.created_at).toLocaleDateString('pt-BR'),
    acoes: ['Visualizar', 'Baixar PDF', 'Preencher campos', 'Anexar arquivo PDF', 'Encaminhar para análise'],
    acoesDesabilitadas: {
      'Preencher campos': !item.editavel || item.tipo === 'PLANO_ATIVIDADES',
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

  return <>
    <ToastAlerta key={confirmacao?.id} mensagem={confirmacao?.mensagem} aoFechar={() => setConfirmacao(null)} />
    {erro && !editor && !anexo && <Alert variant="danger">{erro}</Alert>}
    <CardDocumentos titulo="Documentos do estágio" documentos={[...linhas, ...outrosDocumentos]}
      ocultarId
      exibirData acoesSomenteIcones aoClicarAcao={acionar} />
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
                : <textarea className="form-control" rows={2} maxLength={2000} {...props} />}
            </label>;
          })}
        </form>
      </Modal.Body>
      <Modal.Footer><button className="btn btn-success" form="campos-documento-estagio" disabled={ocupado}>Salvar</button></Modal.Footer>
    </Modal>}
    <Modal show={Boolean(previa)} onHide={() => setPrevia('')} size="xl" centered>
      <Modal.Header closeButton><Modal.Title>Visualizar documento</Modal.Title></Modal.Header>
      <Modal.Body>{previa && <iframe title="Documento de estágio em PDF" className="w-100 border-0" style={{ height: '70vh' }} src={previa} />}</Modal.Body>
    </Modal>
  </>;
}
