import { useEffect, useState } from 'react';
import { Form, Modal } from 'react-bootstrap';
import { CheckCircle2, Download, Eye, FileCheck2, FileText } from 'lucide-react';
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

const NOME_PDF = 'solicitacao-convenio-estagio.pdf';
const ETAPA_DADOS = '/sage/cadastro/empresa';
const SOLICITACAO = 'solicitacao_assinada';
const opcoesPublicas = { skipAuth: true, notifyUnauthorized: false };

function EnvioDocumentos({ dados }) {
  const navigate = useNavigate();
  const [arquivos, setArquivos] = useState({});
  const [erros, setErros] = useState({});
  const [declaracao, setDeclaracao] = useState(false);
  const [pdf, setPdf] = useState('');
  const [previaAberta, setPreviaAberta] = useState(false);
  const [gerando, setGerando] = useState(false);
  const [enviando, setEnviando] = useState(false);
  const [erroGeral, setErroGeral] = useState('');

  const comprovantes = dados.tipo === 'fisica'
    ? [['registro_profissional', 'Documento profissional'], ['comprovante_endereco', 'Comprovante de endereço']]
    : [['contrato_social', 'Contrato social'], ['certidao_receita', 'Certidão da Receita'], ['comprovante_endereco', 'Comprovante de endereço']];
  const documentos = [[SOLICITACAO, 'Solicitação assinada'], ...comprovantes];

  useEffect(() => () => { if (pdf) URL.revokeObjectURL(pdf); }, [pdf]);

  async function gerar() {
    if (gerando || enviando) return;
    setGerando(true);
    setErroGeral('');
    try {
      const { data } = await api.post('/empresas/cadastro/previa', {
        ...dadosEmpresaApi(dados),
        inicio_pretendido: dados.dataInicio, fim_pretendido: dados.dataFim,
        supervisor_nome: dados.nomeSupervisor.trim(), supervisor_cargo: dados.cargoSupervisor.trim(),
        supervisor_email: dados.emailSupervisor.trim(),
      }, { ...opcoesPublicas, responseType: 'blob' });
      if (data.type !== 'application/pdf') throw new Error('Não foi possível gerar o PDF.');
      setPdf(URL.createObjectURL(data));
      setPreviaAberta(true);
    } catch (erro) {
      setErroGeral(erro.status === 422 ? 'Confira os dados da primeira etapa antes de gerar o documento.' : erro.message);
    } finally {
      setGerando(false);
    }
  }

  function selecionar(campo, evento) {
    const arquivo = evento.target.files?.[0];
    const erro = arquivo ? validarDocumentoCadastro(arquivo, campo === SOLICITACAO) : '';
    setArquivos((atuais) => ({ ...atuais, [campo]: erro ? undefined : arquivo }));
    setErros((atuais) => ({ ...atuais, [campo]: erro }));
    if (erro) evento.target.value = '';
  }

  async function enviar(evento) {
    evento.preventDefault();
    if (enviando || gerando) return;
    const falhas = Object.fromEntries(documentos.map(([campo]) => [
      campo, validarDocumentoCadastro(arquivos[campo], campo === SOLICITACAO),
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
    for (const [campo, valor] of Object.entries(dadosEmpresaApi(dados))) formulario.append(campo, valor);
    formulario.append('password', dados.senha);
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
    const pdfApenas = campo === SOLICITACAO;
    const id = `cadastro-${campo}`;
    return (
      <Form.Group controlId={id} key={campo}>
        <Form.Label>{titulo}</Form.Label>
        <Form.Control type="file" required disabled={enviando} isInvalid={Boolean(erros[campo])}
          accept={pdfApenas ? '.pdf,application/pdf' : '.pdf,.png,.jpg,.jpeg,application/pdf,image/png,image/jpeg'}
          onChange={(evento) => selecionar(campo, evento)}
          aria-describedby={`${id}-ajuda${erros[campo] ? ` ${id}-erro` : ''}`} />
        <Form.Text id={`${id}-ajuda`}>
          {arquivos[campo] ? formatarTamanhoArquivo(arquivos[campo].size) : `${pdfApenas ? 'PDF' : 'PDF, PNG ou JPG'} de até 5 MB.`}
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
          subtitulo="Etapa 2 de 2 — assine a solicitação e envie os documentos" />
        <Form noValidate onSubmit={enviar} aria-busy={enviando}>
          <section className="documento-card" aria-labelledby="envio-documento-titulo">
            <div className="documento-card-cabecalho">
              <div className="documento-card-icone"><FileCheck2 size={24} aria-hidden="true" /></div>
              <div>
                <h2 id="envio-documento-titulo">Solicitação de convênio de estágio</h2>
                <p>Gere a minuta, confira os dados, baixe o PDF e assine antes de anexar.</p>
              </div>
            </div>
            <div className="documento-acoes mb-4">
              <div className="botoes-documento">
                {!pdf && <Button type="button" tipo="botao-sage-verde" disabled={gerando || enviando} onClick={gerar}>
                  <FileText size={17} aria-hidden="true" /> {gerando ? 'Gerando PDF…' : 'Gerar documento'}
                </Button>}
                {pdf && <>
                  <Button type="button" tipo="botao-acao-contorno" onClick={() => setPreviaAberta(true)}>
                    <Eye size={17} aria-hidden="true" /> Visualizar PDF
                  </Button>
                  <Button tipo="botao-sage-verde" href={pdf} download={NOME_PDF}>
                    <Download size={17} aria-hidden="true" /> Baixar PDF
                  </Button>
                </>}
              </div>
            </div>
            {erroGeral && <p className="alert alert-danger" role="alert">{erroGeral}</p>}
            {campoArquivo(SOLICITACAO, 'Solicitação assinada')}
            <h3 className="h6 mt-4 mb-3">Documentos comprobatórios</h3>
            <div className="d-grid gap-3">{comprovantes.map(([campo, titulo]) => campoArquivo(campo, titulo))}</div>
            <div className={`documento-declaracao${erros.declaracao ? ' documento-declaracao-invalida' : ''}`}>
              <Form.Check id="cadastro-declaracao" checked={declaracao} disabled={enviando}
                onChange={(evento) => {
                  setDeclaracao(evento.target.checked);
                  setErros((atuais) => ({ ...atuais, declaracao: '' }));
                }}
                isInvalid={Boolean(erros.declaracao)} aria-describedby={erros.declaracao ? 'cadastro-declaracao-erro' : undefined}
                label="Declaro que a solicitação está assinada e que os documentos são autênticos e legíveis." />
              {erros.declaracao && <p id="cadastro-declaracao-erro" className="documento-erro" role="alert">{erros.declaracao}</p>}
            </div>
          </section>
          <div className="area-botao-documento">
            <Button type="button" tipo="botao-acao-contorno" disabled={enviando || gerando} onClick={() => navigate(ETAPA_DADOS)}>Voltar</Button>
            <Button type="submit" tipo="botao-com-fundo" disabled={enviando || gerando}>
              <CheckCircle2 size={17} aria-hidden="true" /> {enviando ? 'Enviando…' : 'Enviar para análise'}
            </Button>
          </div>
        </Form>
      </main>
      <Modal show={previaAberta} onHide={() => setPreviaAberta(false)} size="xl" centered aria-labelledby="cadastro-previa-titulo">
        <Modal.Header closeButton closeLabel="Fechar prévia">
          <Modal.Title id="cadastro-previa-titulo">Prévia da solicitação de convênio</Modal.Title>
        </Modal.Header>
        <Modal.Body><div className="documento-preview mt-0">{pdf && <iframe src={pdf} title="Solicitação de convênio em PDF" />}</div></Modal.Body>
        <Modal.Footer>
          <Button tipo="botao-acao-contorno" onClick={() => setPreviaAberta(false)}>Fechar</Button>
          <Button tipo="botao-sage-verde" href={pdf} download={NOME_PDF}><Download size={17} aria-hidden="true" /> Baixar PDF</Button>
        </Modal.Footer>
      </Modal>
      <Footer />
    </div>
  );
}

export default function Documentos() {
  const dados = obterCadastroEmpresa();
  return dados ? <EnvioDocumentos dados={dados} /> : <Navigate to={ETAPA_DADOS} replace />;
}
