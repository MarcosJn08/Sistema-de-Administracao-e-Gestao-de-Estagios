import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { Alert, Container } from 'react-bootstrap';
import Button from '../components/Button/Button.jsx';
import Footer from '../components/Footer.jsx';
import Header from '../components/Header.jsx';
import useAuth, { getDashboardPath } from '../hooks/useAuth.js';
import api from '../services/api.js';

export default function ReenviarDocumento() {
  const { documentoId } = useParams();

  return <FormularioReenvio key={documentoId} documentoId={documentoId} />;
}

function FormularioReenvio({ documentoId }) {
  const { user } = useAuth();
  const [documento, setDocumento] = useState(null);
  const [erro, setErro] = useState('');
  const [arquivo, setArquivo] = useState(null);
  const [enviando, setEnviando] = useState(false);
  const [enviado, setEnviado] = useState(false);
  const url = `/documentos/${documentoId}/reenvio`;

  useEffect(() => {
    const controller = new AbortController();

    api.get(url, { signal: controller.signal })
      .then(({ data }) => setDocumento(data.data))
      .catch((failure) => {
        if (!controller.signal.aborted) {
          setErro([404, 422].includes(failure.status)
            ? 'Este documento não está disponível para reenvio nesta conta. Verifique se você entrou com a conta que recebeu o e-mail.'
            : failure.message);
        }
      });

    return () => controller.abort();
  }, [url]);

  async function reenviar(evento) {
    evento.preventDefault();
    if (enviando || (!arquivo && !documento.gerar_controle)) return;
    const dados = new FormData();
    if (arquivo) dados.append('arquivo', arquivo);
    setEnviando(true);
    setErro('');
    try {
      await api.post(url, dados);
      setEnviado(true);
    } catch (failure) {
      setErro(Object.values(failure.errors || {}).flat().join(' ') || failure.message);
    } finally {
      setEnviando(false);
    }
  }

  return (
    <div className="d-flex flex-column min-vh-100">
      <Header paginaAtiva="Documentos" />
      <main className="flex-grow-1 py-4">
        <Container>
          <section className="cartao-sage" aria-labelledby="reenvio-titulo">
            <h1 id="reenvio-titulo" className="cartao-sage-titulo">Corrigir e reenviar documento</h1>
            {!documento && !erro && <p role="status">Carregando documento…</p>}
            {erro && <Alert variant="danger">{erro}</Alert>}
            {documento && <>
              <h2 className="h5">{documento.nome} · Documento #{documento.id}</h2>
              {enviado ? <Alert variant="success" role="status">Documento reenviado com sucesso.</Alert> : (
                <form onSubmit={reenviar}>
                  <p className="mb-1"><strong>Instruções para correção</strong></p>
                  <p style={{ whiteSpace: 'pre-wrap' }}>{documento.motivo}</p>
                  {documento.prazo_reenvio && <p><strong>Prazo para reenvio:</strong> {documento.prazo_reenvio.split('-').reverse().join('/')}</p>}
                  {documento.gerar_controle ? <p>O SAGE gera o PDF do controle com os registros de frequência atuais.</p> : <>
                    <label htmlFor="arquivo-corrigido">PDF corrigido (até 10 MB)</label>
                    <input id="arquivo-corrigido" className="form-control mb-3" type="file" accept=".pdf,application/pdf"
                      required disabled={enviando} onChange={(evento) => setArquivo(evento.target.files?.[0] || null)} />
                  </>}
                  <Button tipo="botao-sage-verde" type="submit" disabled={enviando || (!arquivo && !documento.gerar_controle)}>
                    {enviando ? 'Reenviando…' : documento.gerar_controle ? 'Gerar e reenviar controle' : 'Reenviar documento'}
                  </Button>
                </form>
              )}
            </>}
            <Link className="d-inline-block mt-3" to={getDashboardPath(user?.role)}>Voltar ao painel</Link>
          </section>
        </Container>
      </main>
      <Footer />
    </div>
  );
}
