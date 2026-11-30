import { useEffect, useRef, useState } from 'react';
import { Alert } from 'react-bootstrap';
import { RefreshCw } from 'lucide-react';
import useConsultaApi from '../../hooks/useConsultaApi.js';
import useAuth from '../../hooks/useAuth.js';
import api from '../../services/api.js';
import { dataBr, mensagemApi } from '../../services/vagas.js';
import { nomesAcoes, nomesDocumentos, obterAnexoConvenio, statusConvenio } from '../../services/convenios.js';
import { validarDocumentoCadastro } from '../../utils/cadastroEmpresa.js';
import StatusBadge from '../StatusBadge.jsx';
import '../convenio/ModalAnaliseConvenio.css';

const instrucoesStatus = {
  PENDENTE_ANALISE: 'Sua proposta foi recebida e está aguardando análise pela Direção.',
  AJUSTES_SOLICITADOS: 'Confira as pendências abaixo e corrija o que foi solicitado antes de reenviar.',
  ATIVO: 'A Direção aprovou a proposta e o convênio está vigente.',
  EXPIRADO: 'A vigência terminou. Procure o Núcleo de Estágio para orientações sobre a renovação.',
  REJEITADO: 'A Direção rejeitou a proposta. Consulte o parecer antes de preparar um novo envio.',
};

function CorrecaoDadosEmpresa({ empresa, bloqueado }) {
  const campos = [
    ['ramo_atividade', 'Ramo de atividade'], ['telefone', 'Telefone com DDD'],
    ['endereco', 'Rua / Avenida / Praça'], ['numero', 'Número'], ['bairro', 'Bairro'],
    ['cidade', 'Cidade'], ['estado', 'UF'], ['cep', 'CEP'],
    ...(empresa.tipo === 'juridica' ? [['nome_fantasia', 'Nome fantasia'], ['representante_legal', 'Representante legal'], ['cpf_representante', 'CPF do representante legal']] : []),
  ];
  const limites = {
    ramo_atividade: 120, telefone: 15, endereco: 255, numero: 30, bairro: 100,
    cidade: 100, estado: 2, cep: 9, nome_fantasia: 120, representante_legal: 120, cpf_representante: 14,
  };
  const [valores, setValores] = useState(() => Object.fromEntries(campos.map(([campo]) => [campo, empresa[campo] || ''])));
  const [salvos, setSalvos] = useState(valores);
  const [salvando, setSalvando] = useState(false);
  const [erro, setErro] = useState('');
  const [sucesso, setSucesso] = useState('');

  async function salvar(evento) {
    evento.preventDefault();
    if (salvando || bloqueado) return;
    setSalvando(true);
    setErro('');
    setSucesso('');
    try {
      const atualizados = Object.fromEntries(Object.entries(valores).filter(([campo, valor]) => valor.trim() !== salvos[campo].trim()));
      if (!Object.keys(atualizados).length) {
        setSucesso('Não há alterações para salvar.');
        return;
      }
      const resposta = await api.put('/empresas/me', atualizados);
      setSalvos(valores);
      setSucesso(resposta.data.message || 'Dados atualizados.');
    } catch (falha) { setErro(mensagemApi(falha)); }
    finally { setSalvando(false); }
  }

  return <form onSubmit={salvar} className="mt-4">
    <h3 className="h6">Corrigir dados cadastrais</h3>
    <div className="row g-3">{campos.map(([campo, rotulo]) => <label className="col-12 col-md-6" key={campo}>{rotulo}
      <input className="form-control mt-1" maxLength={limites[campo]} disabled={salvando || bloqueado} value={valores[campo]}
        onChange={(evento) => setValores((atuais) => ({ ...atuais, [campo]: evento.target.value }))} />
    </label>)}</div>
    {erro && <Alert variant="danger" className="mt-3">{erro}</Alert>}
    {sucesso && <Alert variant="success" className="mt-3">{sucesso}</Alert>}
    <button type="submit" className="btn btn-outline-success mt-3" disabled={salvando || bloqueado}>{salvando ? 'Salvando…' : 'Salvar correções'}</button>
  </form>;
}

export default function ConvenioEmpresa({ cadastro, aoReenviar, liberarNovaTentativa = false }) {
  const { user } = useAuth();
  const id = cadastro?.convenio?.id;
  const detalhe = useConsultaApi(id ? `/convenios/${id}` : null, { escopo: user?.id });
  const convenio = detalhe.dados;
  const [arquivos, setArquivos] = useState({});
  const [confirmado, setConfirmado] = useState(false);
  const [enviando, setEnviando] = useState(false);
  const [erro, setErro] = useState('');
  const [sucesso, setSucesso] = useState('');
  const [previa, setPrevia] = useState(null);
  const previaUrl = useRef(null);
  const requisicaoPrevia = useRef(null);

  useEffect(() => () => {
    requisicaoPrevia.current?.abort();
    if (previaUrl.current) URL.revokeObjectURL(previaUrl.current);
  }, []);

  if (!id) return <Alert variant="info">
    Não há uma proposta de convênio vinculada a esta conta. Se você já enviou o cadastro, confira se entrou com o mesmo e-mail ou procure o Núcleo de Estágio.
  </Alert>;
  if (detalhe.erro) return <Alert variant="danger" role="alert">{mensagemApi(detalhe.erro)}{' '}
    <button type="button" className="btn btn-link" onClick={detalhe.recarregar}>Tentar novamente</button>
  </Alert>;
  if (!convenio) return <p role="status">Carregando situação do convênio…</p>;

  const recebeuDecisao = ['AJUSTES_SOLICITADOS', 'REJEITADO'].includes(convenio.status);
  const podeReenviar = convenio.status === 'AJUSTES_SOLICITADOS'
    || (convenio.status === 'REJEITADO' && liberarNovaTentativa);
  const acaoAtual = convenio.status === 'REJEITADO' ? 'rejeicao' : 'devolucao';
  const decisao = convenio.historico?.find((item) => item.acao === acaoAtual);
  const status = statusConvenio[convenio.status];

  async function baixar(documento) {
    try {
      setErro('');
      const blob = await obterAnexoConvenio(id, documento.id);
      const url = URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url;
      link.download = documento.nome;
      link.click();
      window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (falha) { setErro(mensagemApi(falha)); }
  }

  async function visualizar(documento) {
    requisicaoPrevia.current?.abort();
    const controller = new AbortController();
    requisicaoPrevia.current = controller;
    try {
      setErro('');
      const blob = await obterAnexoConvenio(id, documento.id, controller.signal);
      if (controller.signal.aborted) return;
      if (!['application/pdf', 'image/png', 'image/jpeg'].includes(blob.type)) throw new Error('Este arquivo não pode ser visualizado.');
      if (previaUrl.current) URL.revokeObjectURL(previaUrl.current);
      previaUrl.current = URL.createObjectURL(blob);
      setPrevia({ url: previaUrl.current, nome: documento.nome, pdf: blob.type === 'application/pdf' });
    } catch (falha) { if (!controller.signal.aborted) setErro(mensagemApi(falha)); }
  }

  async function reenviar(evento) {
    evento.preventDefault();
    if (enviando) return;
    const formulario = evento.currentTarget;
    if (!arquivos.solicitacao_assinada && !arquivos.salubridade_assinada) {
      setErro('Selecione ao menos um documento corrigido.');
      return;
    }
    if (!confirmado) { setErro('Confirme a autenticidade dos documentos.'); return; }
    for (const arquivo of Object.values(arquivos).filter(Boolean)) {
      const falha = validarDocumentoCadastro(arquivo, true);
      if (falha) { setErro(falha); return; }
    }
    const dados = new FormData();
    dados.append('declaracao', '1');
    Object.entries(arquivos).forEach(([tipo, arquivo]) => { if (arquivo) dados.append(tipo, arquivo); });
    setEnviando(true);
    setErro('');
    try {
      const resposta = await api.post('/empresas/me/reenviar', dados);
      setSucesso(resposta.data.message || 'Documentos reenviados para análise.');
      setArquivos({});
      setConfirmado(false);
      formulario.reset();
      aoReenviar();
    } catch (falha) { setErro(mensagemApi(falha)); }
    finally { setEnviando(false); }
  }

  return <section className="cartao-sage p-3 p-md-4 mb-4" aria-labelledby="convenio-empresa-titulo">
    <div className="d-flex align-items-start justify-content-between flex-wrap gap-3 mb-3">
      <div>
        <h2 id="convenio-empresa-titulo" className="h4 mb-1">{convenio.empresa.razao_social}</h2>
        <p className="small text-secondary mb-0">Protocolo #{convenio.id} · Enviado em {dataBr(convenio.submetido_em)}</p>
      </div>
      <button type="button" className="btn btn-outline-success btn-sm d-inline-flex align-items-center gap-2" disabled={enviando || Object.values(arquivos).some(Boolean)}
        onClick={aoReenviar}><RefreshCw size={15} aria-hidden="true" /> Atualizar situação</button>
    </div>
    <p className="mb-2"><strong>Situação:</strong>{' '}
      <StatusBadge status={convenio.status === 'ATIVO' ? 'Aprovado · Vigente' : status?.rotulo || convenio.status} variante={status?.variante} />
    </p>
    <p>{instrucoesStatus[convenio.status]}</p>
    {convenio.data_inicio && convenio.data_vencimento && <p>Vigência: {dataBr(convenio.data_inicio)} a {dataBr(convenio.data_vencimento)}.</p>}
    {sucesso && <Alert variant="success" role="status">{sucesso}</Alert>}
    {erro && <Alert variant="danger" role="alert">{erro}</Alert>}
    {recebeuDecisao && <Alert variant={convenio.status === 'REJEITADO' ? 'danger' : 'warning'}>
      <strong>{convenio.status === 'REJEITADO' ? 'Proposta rejeitada' : 'Ajustes solicitados pela Direção'}</strong>
      {decisao?.parecer && <p className="mb-1 mt-2">Motivo: {decisao.parecer}</p>}
      {decisao?.itens_pendencia?.length > 0 && <ul className="mb-0">{decisao.itens_pendencia.map((item) => <li key={item}>{item}</li>)}</ul>}
    </Alert>}
    <h3 className="h6 mt-3">Documentos enviados</h3>
    {convenio.documentos?.length ? <ul className="list-unstyled d-grid gap-2">
      {convenio.documentos.map((documento) => <li key={documento.id} className="d-flex align-items-center justify-content-between flex-wrap gap-2">
        <span>{nomesDocumentos[documento.tipo] || documento.nome}</span>
        <span className="d-flex gap-2">
          <button type="button" className="btn btn-outline-success btn-sm" onClick={() => visualizar(documento)}>Visualizar</button>
          <button type="button" className="btn btn-outline-success btn-sm" onClick={() => baixar(documento)}>Baixar</button>
        </span>
      </li>)}
    </ul> : <p>Não há documentos anexados.</p>}
    {previa && <div className="mt-3">
      {previa.pdf ? <iframe className="analise-convenio-previa" src={previa.url} title={`Prévia de ${previa.nome}`} />
        : <img src={previa.url} alt={`Prévia de ${previa.nome}`} className="img-fluid d-block" />}
      <button type="button" className="btn btn-outline-secondary btn-sm mt-2" onClick={() => { setPrevia(null); URL.revokeObjectURL(previaUrl.current); previaUrl.current = null; }}>Fechar prévia</button>
    </div>}
    {podeReenviar && <CorrecaoDadosEmpresa key={cadastro.id} empresa={cadastro} bloqueado={enviando} />}
    {podeReenviar && <form onSubmit={reenviar} className="d-grid gap-3 mt-4">
      <h3 className="h6 mb-0">Enviar documentos corrigidos</h3>
      <label>Ficha cadastral ou convênio assinado (PDF)
        <input className="form-control mt-1" type="file" accept=".pdf,application/pdf" disabled={enviando} onChange={(evento) => setArquivos((atuais) => ({ ...atuais, solicitacao_assinada: evento.target.files?.[0] }))} />
      </label>
      <label>Termo de salubridade assinado (PDF)
        <input className="form-control mt-1" type="file" accept=".pdf,application/pdf" disabled={enviando} onChange={(evento) => setArquivos((atuais) => ({ ...atuais, salubridade_assinada: evento.target.files?.[0] }))} />
      </label>
      <label><input type="checkbox" checked={confirmado} disabled={enviando} onChange={(evento) => setConfirmado(evento.target.checked)} /> Confirmo que os arquivos estão assinados, autênticos e legíveis.</label>
      <button className="btn btn-success" type="submit" disabled={enviando}>{enviando ? 'Enviando…' : 'Reenviar para análise'}</button>
    </form>}
    {convenio.historico?.length > 0 && <details className="border-top mt-4 pt-3">
      <summary className="fw-semibold">Histórico da proposta</summary>
      <ul className="list-unstyled d-grid gap-2 mt-3 mb-0">{convenio.historico.map((evento) => <li key={evento.id}>
        <strong>{nomesAcoes[evento.acao] ?? evento.acao}</strong> · {dataBr(evento.registrado_em)}
        {evento.parecer && <p className="mb-0">{evento.parecer}</p>}
      </li>)}</ul>
    </details>}
  </section>;
}
