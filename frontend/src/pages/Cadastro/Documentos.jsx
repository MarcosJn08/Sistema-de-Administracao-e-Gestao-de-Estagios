import { useEffect, useRef, useState } from 'react';
import { Form } from 'react-bootstrap';
import { CheckCircle2, Download, FileCheck2 } from 'lucide-react';
import { Navigate, useNavigate } from 'react-router-dom';
import './Documento.css';
import HeaderCadastro from '../../components/cadastro/HeaderCadastro.jsx';
import TituloCadastro from '../../components/cadastro/TituloCadastro.jsx';
import Button from '../../components/Button/Button.jsx';
import Footer from '../../components/Footer.jsx';
import api from '../../services/api.js';
import {
  dadosEmpresaApi, formatarTamanhoArquivo, guardarCadastroEmpresa, obterCadastroEmpresa, validarDocumentoCadastro,
} from '../../utils/cadastroEmpresa.js';

const ETAPA_DADOS = '/sage/cadastro/empresa';
const SOLICITACAO = 'solicitacao_assinada';
const SALUBRIDADE = 'salubridade_assinada';
const opcoesPublicas = { skipAuth: true, notifyUnauthorized: false };

function EnvioDocumentos({ dados }) {
  const navigate = useNavigate();
  const [arquivos, setArquivos] = useState({});
  const [erros, setErros] = useState({});
  const [declaracao, setDeclaracao] = useState(false);
  const [pdfs, setPdfs] = useState({});
  const urls = useRef([]);
  const [gerando, setGerando] = useState(true);
  const [enviando, setEnviando] = useState(false);
  const [erroGeral, setErroGeral] = useState('');

  const documentos = [[SOLICITACAO, dados.tipo === 'fisica' ? 'Ficha cadastral do profissional liberal' : 'Convênio para concessão de estágio supervisionado'], [SALUBRIDADE, 'Termo de declaração de conformidade da salubridade']];

  useEffect(() => {
    let ativo = true;
    const gerarPrevias = async () => {
      const payload = {
        ...dadosEmpresaApi(dados),
        supervisor_nome: dados.nomeSupervisor.trim(), supervisor_cargo: dados.cargoSupervisor.trim(),
        supervisor_email: dados.emailSupervisor.trim(),
      };
      const resultados = await Promise.allSettled([
        api.post('/empresas/cadastro/previa', payload, { ...opcoesPublicas, responseType: 'blob' }),
        api.post('/empresas/cadastro/previa-salubridade', payload, { ...opcoesPublicas, responseType: 'blob' }),
      ]);
      if (!ativo) return;
      const novos = {};
      resultados.forEach((resultado, indice) => {
        if (resultado.status === 'fulfilled' && resultado.value.data.type === 'application/pdf') {
          const url = URL.createObjectURL(resultado.value.data);
          urls.current.push(url);
          novos[[SOLICITACAO, SALUBRIDADE][indice]] = url;
        }
      });
      setPdfs(novos);
      if (Object.keys(novos).length !== 2) setErroGeral('Não foi possível gerar todos os documentos. Volte e confira os dados da primeira etapa.');
      setGerando(false);
    };
    gerarPrevias();
    return () => { ativo = false; urls.current.forEach((url) => URL.revokeObjectURL(url)); urls.current = []; };
  }, [dados]);

  function selecionar(campo, evento) {
    const arquivo = evento.target.files?.[0];
    const erro = arquivo ? validarDocumentoCadastro(arquivo, campo === SOLICITACAO || campo === SALUBRIDADE) : '';
    setArquivos((atuais) => ({ ...atuais, [campo]: erro ? undefined : arquivo }));
    setErros((atuais) => ({ ...atuais, [campo]: erro }));
    if (erro) evento.target.value = '';
  }

  async function enviar(evento) {
    evento.preventDefault();
    if (enviando || gerando) return;
    const falhas = Object.fromEntries(documentos.map(([campo]) => [
      campo, validarDocumentoCadastro(arquivos[campo], campo === SOLICITACAO || campo === SALUBRIDADE),
    ]));
    falhas.declaracao = declaracao ? '' : 'Confirme a declaração antes de concluir.';
    setErros(falhas);
    setErroGeral('');
    const primeiroErro = Object.keys(falhas).find((campo) => falhas[campo]);
    if (primeiroErro) {
      document.getElementById(`cadastro-${primeiroErro}`)?.focus();
      return;
    }

    const formulario = new FormData();
    for (const [campo, valor] of Object.entries(dadosEmpresaApi(dados))) {
      if (Array.isArray(valor)) valor.forEach((item, indice) => formulario.append(`${campo}[${indice}]`, item));
      else formulario.append(campo, valor);
    }
    formulario.append('password', dados.senha);
    formulario.append('supervisor_nome', dados.nomeSupervisor.trim());
    formulario.append('supervisor_cargo', dados.cargoSupervisor.trim());
    formulario.append('supervisor_formacao', dados.formacaoSupervisor.trim());
    formulario.append('supervisor_telefone', dados.telefoneSupervisor.replace(/\D/g, ''));
    formulario.append('supervisor_email', dados.emailSupervisor.trim());
    formulario.append('declaracao', '1');
    for (const [campo] of documentos) formulario.append(campo, arquivos[campo]);
    setEnviando(true);
    try {
      const { data: resposta } = await api.post('/empresas/cadastro', formulario, { ...opcoesPublicas, timeout: 60000 });
      const cadastro = resposta.data;
      guardarCadastroEmpresa(undefined);
      navigate('/sage/cadastro/confirmacao', {
        replace: true,
        state: { pedido: `#${cadastro.convenio.id}`, enviadoEm: cadastro.criado_em },
      });
    } catch (erro) {
      const detalhes = Object.fromEntries(Object.entries(erro.errors ?? {}).map(([campo, mensagens]) => [campo, mensagens.join(' ')]));
      setErros(detalhes);
      const outros = Object.entries(detalhes)
        .filter(([campo]) => campo !== 'declaracao' && !documentos.some(([nome]) => nome === campo))
        .map(([, mensagem]) => mensagem);
      setErroGeral(outros.join(' ') || erro.message);
    } finally {
      setEnviando(false);
    }
  }

  function campoArquivo(campo, titulo) {
    const id = `cadastro-${campo}`;
    return (
      <Form.Group controlId={id} key={campo}>
        <Form.Label>{titulo}</Form.Label>
        <Form.Control type="file" required disabled={enviando} isInvalid={Boolean(erros[campo])}
          accept=".pdf,application/pdf"
          onChange={(evento) => selecionar(campo, evento)}
          aria-describedby={`${id}-ajuda${erros[campo] ? ` ${id}-erro` : ''}`} />
        <Form.Text id={`${id}-ajuda`}>
          {arquivos[campo] ? formatarTamanhoArquivo(arquivos[campo].size) : 'PDF de até 5 MB.'}
        </Form.Text>
        {erros[campo] && <Form.Control.Feedback type="invalid" id={`${id}-erro`}>{erros[campo]}</Form.Control.Feedback>}
      </Form.Group>
    );
  }

  return (
    <div className="documento-page d-flex flex-column min-vh-100">
      <HeaderCadastro passo01="passo-concluido" passo02="passo-concluido" />
      <main className="documento-content flex-grow-1">
        <TituloCadastro icone="bi bi-file-earmark-check-fill" titulo="Cadastro de Empresa"
          subtitulo="Etapa 2 de 2 — confira, assine e envie os documentos" />
        <Form noValidate onSubmit={enviar} aria-busy={enviando}>
          <section className="documento-card" aria-labelledby="envio-documento-titulo">
            <div className="documento-card-cabecalho">
              <div className="documento-card-icone"><FileCheck2 size={24} aria-hidden="true" /></div>
              <div>
                <h2 id="envio-documento-titulo">Documentos do cadastro</h2>
                <p>Confira os documentos preenchidos, baixe, assine e anexe os PDFs.</p>
              </div>
            </div>
            {documentos.map(([tipo, titulo]) => <div key={tipo} className="documento-bloco">
              <div className="documento-acoes">
              <h3 className="h6 mb-0">{titulo}</h3>
              <div className="botoes-documento">
                {pdfs[tipo] && <Button tipo="botao-sage-verde" href={pdfs[tipo]} download={tipo === SALUBRIDADE ? 'declaracao-salubridade.pdf' : dados.tipo === 'fisica' ? 'ficha-profissional-liberal.pdf' : 'convenio-estagio.pdf'}>
                    <Download size={17} aria-hidden="true" /> Baixar PDF
                  </Button>}
              </div>
              </div>
              <div className="documento-preview">
                {pdfs[tipo] ? <iframe src={pdfs[tipo]} title={`Prévia de ${titulo}`} /> : <p role="status">{gerando ? 'Carregando documento…' : 'Documento indisponível.'}</p>}
              </div>
            </div>)}
            {erroGeral && <p className="alert alert-danger" role="alert">{erroGeral}</p>}
            <div className="documento-anexos">
              <h3 className="h6">Anexe os documentos assinados</h3>
              <div className="documento-anexos-campos">
                {documentos.map(([tipo, titulo]) => campoArquivo(tipo, `${titulo} assinado`))}
              </div>
            </div>
            <div className={`documento-declaracao${erros.declaracao ? ' documento-declaracao-invalida' : ''}`}>
              <Form.Check id="cadastro-declaracao" checked={declaracao} disabled={enviando}
                onChange={(evento) => {
                  setDeclaracao(evento.target.checked);
                  setErros((atuais) => ({ ...atuais, declaracao: '' }));
                }}
                isInvalid={Boolean(erros.declaracao)} aria-describedby={erros.declaracao ? 'cadastro-declaracao-erro' : undefined}
                label="Declaro que os dois documentos estão assinados, autênticos e legíveis." />
              {erros.declaracao && <p id="cadastro-declaracao-erro" className="documento-erro" role="alert">{erros.declaracao}</p>}
            </div>
          </section>
          <div className="area-botao-documento">
            <Button type="button" tipo="botao-acao-contorno" disabled={enviando || gerando} onClick={() => navigate(ETAPA_DADOS)}>Voltar</Button>
            <Button type="submit" tipo="botao-com-fundo" disabled={enviando || gerando || !declaracao || documentos.some(([tipo]) => !arquivos[tipo])}>
              <CheckCircle2 size={17} aria-hidden="true" /> {enviando ? 'Enviando…' : 'Enviar para análise'}
            </Button>
          </div>
        </Form>
      </main>
      <Footer />
    </div>
  );
}

export default function Documentos() {
  const dados = obterCadastroEmpresa();
  return dados ? <EnvioDocumentos dados={dados} /> : <Navigate to={ETAPA_DADOS} replace />;
}
