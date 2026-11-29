import { useEffect, useRef, useState } from 'react';
import { Alert } from 'react-bootstrap';
import useConsultaApi from '../../hooks/useConsultaApi.js';
import api from '../../services/api.js';
import { mensagemApi } from '../../services/vagas.js';
import { nomesDocumentos, obterAnexoConvenio, statusConvenio } from '../../services/convenios.js';
import '../convenio/ModalAnaliseConvenio.css';

function CorrecaoDadosEmpresa({ empresa, aoSalvar }) {
  const campos = [
    ['ramo_atividade', 'Ramo de atividade'], ['telefone', 'Telefone com DDD'],
    ['endereco', 'Rua / Avenida / Praça'], ['cidade', 'Cidade'], ['estado', 'UF'], ['cep', 'CEP'],
    ...(empresa.tipo === 'juridica' ? [['representante_legal', 'Representante legal']] : []),
  ];
  const [valores, setValores] = useState(() => Object.fromEntries(campos.map(([campo]) => [campo, empresa[campo] || ''])));
  const [salvando, setSalvando] = useState(false);
  const [erro, setErro] = useState('');
  const [sucesso, setSucesso] = useState('');

  async function salvar(evento) {
    evento.preventDefault();
    setSalvando(true);
    setErro('');
    try {
      const resposta = await api.put('/empresas/me', valores);
      setSucesso(resposta.data.message || 'Dados atualizados.');
      aoSalvar();
    } catch (falha) { setErro(mensagemApi(falha)); }
    finally { setSalvando(false); }
  }

  return <form onSubmit={salvar} className="mt-4">
    <h3 className="h6">Corrigir dados cadastrais</h3>
    <div className="row g-3">{campos.map(([campo, rotulo]) => <label className="col-12 col-md-6" key={campo}>{rotulo}
      <input className="form-control mt-1" required value={valores[campo]} onChange={(evento) => setValores((atuais) => ({ ...atuais, [campo]: evento.target.value }))} />
    </label>)}</div>
    {erro && <Alert variant="danger" className="mt-3">{erro}</Alert>}
    {sucesso && <Alert variant="success" className="mt-3">{sucesso}</Alert>}
    <button type="submit" className="btn btn-outline-success mt-3" disabled={salvando}>{salvando ? 'Salvando…' : 'Salvar correções'}</button>
  </form>;
}

export default function ConvenioEmpresa() {
  const lista = useConsultaApi('/convenios?per_page=1');
  const id = lista.dados?.items?.[0]?.id;
  const detalhe = useConsultaApi(id ? `/convenios/${id}` : null);
  const cadastro = useConsultaApi('/empresas/me');
  const convenio = detalhe.dados;
  const [arquivos, setArquivos] = useState({});
  const [confirmado, setConfirmado] = useState(false);
  const [enviando, setEnviando] = useState(false);
  const [erro, setErro] = useState('');
  const [sucesso, setSucesso] = useState('');
  const [previa, setPrevia] = useState(null);
  const previaUrl = useRef(null);

  useEffect(() => () => { if (previaUrl.current) URL.revokeObjectURL(previaUrl.current); }, []);

  if (lista.erro || detalhe.erro) return <Alert variant="danger">Não foi possível consultar o convênio. <button type="button" className="btn btn-link" onClick={() => { lista.recarregar(); detalhe.recarregar(); }}>Tentar novamente</button></Alert>;
  if (!id) return lista.carregando ? <p role="status">Carregando convênio…</p> : null;
  if (!convenio) return <p role="status">Carregando situação do convênio…</p>;

  const podeReenviar = ['AJUSTES_SOLICITADOS', 'REJEITADO'].includes(convenio.status);
  const decisao = (convenio.historico || []).find((item) => ['devolucao', 'rejeicao'].includes(item.acao));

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
    try {
      setErro('');
      const blob = await obterAnexoConvenio(id, documento.id);
      if (previaUrl.current) URL.revokeObjectURL(previaUrl.current);
      previaUrl.current = URL.createObjectURL(blob);
      setPrevia({ url: previaUrl.current, nome: documento.nome });
    } catch (falha) { setErro(mensagemApi(falha)); }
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
      lista.recarregar();
      detalhe.recarregar();
    } catch (falha) { setErro(mensagemApi(falha)); }
    finally { setEnviando(false); }
  }

  return <section className="card-tabela-empresa mb-4" aria-labelledby="convenio-empresa-titulo">
    <h2 id="convenio-empresa-titulo" className="h4">Seu convênio</h2>
    <p className="mb-2"><strong>Situação:</strong> {statusConvenio[convenio.status]?.rotulo || convenio.status}</p>
    {sucesso && <Alert variant="success" role="status">{sucesso}</Alert>}
    {erro && <Alert variant="danger" role="alert">{erro}</Alert>}
    {podeReenviar && <Alert variant={convenio.status === 'REJEITADO' ? 'danger' : 'warning'}>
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
      <iframe className="analise-convenio-previa" src={previa.url} title={`Prévia de ${previa.nome}`} />
      <button type="button" className="btn btn-outline-secondary btn-sm mt-2" onClick={() => { setPrevia(null); URL.revokeObjectURL(previaUrl.current); previaUrl.current = null; }}>Fechar prévia</button>
    </div>}
    {podeReenviar && cadastro.dados && <CorrecaoDadosEmpresa key={cadastro.dados.id} empresa={cadastro.dados} aoSalvar={() => { cadastro.recarregar(); detalhe.recarregar(); }} />}
    {podeReenviar && <form onSubmit={reenviar} className="d-grid gap-3 mt-4">
      <h3 className="h6 mb-0">Enviar documentos corrigidos</h3>
      <label>Ficha cadastral ou convênio assinado (PDF)
        <input className="form-control mt-1" type="file" accept=".pdf,application/pdf" onChange={(evento) => setArquivos((atuais) => ({ ...atuais, solicitacao_assinada: evento.target.files?.[0] }))} />
      </label>
      <label>Termo de salubridade assinado (PDF)
        <input className="form-control mt-1" type="file" accept=".pdf,application/pdf" onChange={(evento) => setArquivos((atuais) => ({ ...atuais, salubridade_assinada: evento.target.files?.[0] }))} />
      </label>
      <label><input type="checkbox" checked={confirmado} onChange={(evento) => setConfirmado(evento.target.checked)} /> Confirmo que os arquivos estão assinados, autênticos e legíveis.</label>
      <button className="btn btn-success" type="submit" disabled={enviando}>{enviando ? 'Enviando…' : 'Reenviar para análise'}</button>
    </form>}
  </section>;
}
