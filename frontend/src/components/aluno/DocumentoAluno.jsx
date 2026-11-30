import { useEffect, useState } from 'react';
import { Modal } from 'react-bootstrap';
import { CheckCircle2, Clock3, Download, ExternalLink, FileText, Maximize2 } from 'lucide-react';
import StatusBadge from '../StatusBadge.jsx';
import api from '../../services/api.js';
import {
  assinaturaPartes,
  buscarStatusAssinaturas,
  exigeHomologacaoFinal,
  iniciarAssinaturaDocuSign,
  pendenciasAssinaturas,
  podeAvaliarDocumentoAluno,
} from '../../utils/gestaoAluno.js';

export default function DocumentoAluno({ documento, perfil = 'professor', aoAtualizar, abrirPrevia = false }) {
  const [decisao, setDecisao] = useState(null);
  const devolvendo = decisao === 'devolver';
  const [visualizando, setVisualizando] = useState(false);
  const [erro, setErro] = useState('');
  const [salvando, setSalvando] = useState(false);
  const [baixando, setBaixando] = useState(false);
  const [arquivoRevisado, setArquivoRevisado] = useState(null);
  const [versaoArquivo, setVersaoArquivo] = useState(0);
  const [temArquivoOrientador, setTemArquivoOrientador] = useState(Boolean(documento.temArquivoOrientador));
  const [temArquivoDirecao, setTemArquivoDirecao] = useState(Boolean(documento.temArquivoDirecao));
  const [previaAberta, setPreviaAberta] = useState(abrirPrevia);
  const [modalExpandido, setModalExpandido] = useState(false);
  const [previa, setPrevia] = useState(null);
  const [infoAssinaturas, setInfoAssinaturas] = useState(null);
  const [assinando, setAssinando] = useState(false);
  const [sucessoAssinatura, setSucessoAssinatura] = useState('');
  const urlArquivo = documento.download || `/estagios/${documento.estagioId}/documentos/${documento.id}/download`;

  // Carrega status detalhado de assinaturas via API se disponível
  useEffect(() => {
    if (!documento.id) return;
    let ativo = true;
    buscarStatusAssinaturas(documento.id)
      .then((dados) => {
        if (ativo && dados) setInfoAssinaturas(dados);
      })
      .catch(() => {
        // Fallback silencioso se o documento não possuir rota de assinaturas vinculada ainda
      });
    return () => { ativo = false; };
  }, [documento.id]);

  useEffect(() => {
    if ((!previaAberta && !modalExpandido) || !documento.temArquivo) return;
    const controller = new AbortController();
    let url;
    api.get(urlArquivo, { responseType: 'blob', signal: controller.signal })
      .then(({ data }) => {
        if (controller.signal.aborted) return;
        url = URL.createObjectURL(data);
        setPrevia({ url });
      })
      .catch((error) => {
        if (!controller.signal.aborted) setPrevia({ erro: error.message });
      });
    return () => {
      controller.abort();
      if (url) URL.revokeObjectURL(url);
    };
  }, [previaAberta, documento.temArquivo, urlArquivo, versaoArquivo]);

  function alternarPrevia() {
    setPrevia(null);
    setPreviaAberta((aberta) => !aberta);
  }

  const integrado = documento.integrado || documento.estagioId != null;
  const homologacaoFinal = !integrado && exigeHomologacaoFinal(documento);
  const diretor = perfil === 'diretor';
  const podeAvaliar = typeof aoAtualizar === 'function'
    && (integrado ? documento.podeAvaliar : podeAvaliarDocumentoAluno(documento, perfil));
  const exigePdfOrientador = perfil === 'professor' && integrado
    && ['TCE', 'PLANO_ATIVIDADES', 'RELATORIO_ESTAGIO'].includes(documento.tipo);
  const exigePdfDirecao = diretor && integrado && ['TCE', 'PLANO_ATIVIDADES'].includes(documento.tipo);
  const assinaturasDinamicas = infoAssinaturas?.assinaturas || documento.assinaturas || {};
  const pendencias = infoAssinaturas?.pendencias ?? (diretor && homologacaoFinal ? pendenciasAssinaturas({ ...documento, assinaturas: assinaturasDinamicas }) : []);
  const aprovado = homologacaoFinal
    ? documento.aprovadoPelaDirecao || (['Aprovado', 'Deferido'].includes(documento.status) && (assinaturasDinamicas?.direcao === 'assinado' || assinaturasDinamicas?.ifnmg?.assinado))
    : ['Aprovado', 'Deferido'].includes(documento.status);
  const parecerAprovado = documento.parecerProfessor === 'Aprovado' && documento.status === 'Em análise';
  
  const partesDinamicas = infoAssinaturas?.partes_requeridas;
  const partes = partesDinamicas || (documento.tipo === 'tce' ? ['empresa', 'aluno', 'direcao']
    : documento.tipo === 'ficha-matricula' ? ['aluno', 'direcao'] : Object.keys(assinaturasDinamicas));

  const parteUsuario = ['diretor', 'professor'].includes(perfil) ? 'ifnmg' : perfil === 'empresa' ? 'empresa' : 'aluno';
  const jaAssinou = assinaturasDinamicas[parteUsuario]?.assinado || assinaturasDinamicas[parteUsuario] === 'assinado'
    || (parteUsuario === 'ifnmg' && (assinaturasDinamicas.direcao === 'assinado' || assinaturasDinamicas.direcao?.assinado));
  const temArquivoAnexado = Boolean(documento.temArquivo || documento.tem_arquivo || documento.arquivo_path || documento.url);
  const tiposAssinaveis = ['TCE', 'tce', 'FICHA_MATRICULA', 'ficha-matricula', 'PLANO_ATIVIDADES', 'plano-atividades', 'plano_atividades'];
  const podeAssinarDigitalmente = !jaAssinou && !aprovado && temArquivoAnexado && ['aluno', 'diretor', 'professor', 'empresa'].includes(perfil)
    && tiposAssinaveis.includes(String(documento.tipo || ''));

  const executarAssinaturaDocuSign = async () => {
    if (assinando) return;
    setAssinando(true);
    setErro('');
    setSucessoAssinatura('');
    try {
      const sessao = await iniciarAssinaturaDocuSign(documento.id, window.location.href);
      if (sessao?.signing_url) {
        window.location.href = sessao.signing_url;
      }
    } catch (err) {
      setErro(err.message || 'Erro ao conectar com DocuSign.');
      setAssinando(false);
    }
  };

  const atualizar = async (acao) => {
    if (salvando) return;
    setSalvando(true);
    try {
      await aoAtualizar({ ...acao, documentoId: documento.id });
      setErro('');
      setDecisao(null);
    } catch (error) {
      setErro(Object.values(error.errors || {}).flat().join(' ') || error.message);
    } finally {
      setSalvando(false);
    }
  };

  const baixar = async () => {
    setBaixando(true);
    setErro('');
    try {
      const { data } = await api.get(documento.download || '/estagios/' + documento.estagioId + '/documentos/' + documento.id + '/download', { responseType: 'blob' });
      const url = URL.createObjectURL(data);
      const link = document.createElement('a');
      link.href = url;
      link.download = 'documento-' + documento.id + '.pdf';
      link.click();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (error) {
      setErro(error.message);
    } finally {
      setBaixando(false);
    }
  };

  async function atualizarPdf(evento) {
    evento.preventDefault();
    if (!arquivoRevisado || salvando) return;
    const formulario = evento.currentTarget;
    setSalvando(true);
    setErro('');
    try {
      const dados = new FormData();
      dados.append('arquivo', arquivoRevisado);
      const destino = diretor ? 'arquivo-direcao' : 'arquivo-orientador';
      await api.post(`/estagios/${documento.estagioId}/documentos/${documento.id}/${destino}`, dados);
      if (diretor) setTemArquivoDirecao(true);
      else setTemArquivoOrientador(true);
      setPrevia(null);
      setPreviaAberta(true);
      setVersaoArquivo((atual) => atual + 1);
      setArquivoRevisado(null);
      formulario.reset();
    } catch (error) {
      setErro(Object.values(error.errors || {}).flat().join(' ') || error.message);
    } finally {
      setSalvando(false);
    }
  }

  return (
    <li className="perfil-aluno-documento">
      <div className="perfil-aluno-documento-cabecalho">
        <div>
          <h4>{integrado && documento.temArquivo
            ? <button type="button" className="btn btn-link text-start p-0 fw-bold" onClick={alternarPrevia}
                aria-expanded={previaAberta}>{documento.nome}</button>
            : documento.nome}</h4>
          {documento.empresa && <p className="perfil-aluno-documento-data">{documento.empresa} · Estágio #{documento.estagioId}</p>}
          <p className="perfil-aluno-documento-data">Registro: {documento.data || 'Não informado'}</p>
        </div>
        <StatusBadge status={documento.status} />
      </div>
      {homologacaoFinal && <p className="perfil-aluno-alcada">Homologação final da Direção</p>}
      {homologacaoFinal && parecerAprovado && !aprovado && <p className="perfil-aluno-ajuda">Parecer do professor aprovado. Aguardando homologação da Direção.</p>}
      {documento.descricao && <p className="perfil-aluno-documento-descricao">{documento.descricao}</p>}
      {partes.length > 0 && <div className="perfil-aluno-assinaturas" aria-label="Status das assinaturas digitais">
        <span>Assinaturas digitais</span>
        <ul>{partes.map((parte) => {
          const dadosParte = assinaturasDinamicas?.[parte];
          const assinada = dadosParte === 'assinado' || dadosParte?.assinado;
          const dataAssinatura = dadosParte?.assinado_em ? new Date(dadosParte.assinado_em).toLocaleDateString('pt-BR') : null;
          const Icone = assinada ? CheckCircle2 : Clock3;
          return <li key={parte} className={assinada ? 'assinatura-concluida' : 'assinatura-pendente'}>
            <Icone size={13} aria-hidden="true" />
            {assinaturaPartes[parte] || parte}: {assinada ? `Assinado${dataAssinatura ? ` (${dataAssinatura})` : ''}` : 'Pendente'}
          </li>;
        })}</ul>
      </div>}
      {sucessoAssinatura && <p className="text-success small mb-1" role="status">{sucessoAssinatura}</p>}
      {documento.justificativa && <p className="perfil-aluno-justificativa"><strong>Motivo da devolução:</strong> {documento.justificativa}</p>}
      {erro && <p className="perfil-aluno-erro" role="alert">{erro}</p>}
      <div className="perfil-aluno-acoes">
        {podeAssinarDigitalmente && (
          <button
            type="button"
            className="perfil-aluno-botao perfil-aluno-botao-primario d-inline-flex align-items-center gap-1"
            disabled={assinando}
            onClick={executarAssinaturaDocuSign}
            style={{ backgroundColor: '#1e3a8a', borderColor: '#1e3a8a', color: '#fff' }}
            aria-label={`Assinar com DocuSign ${documento.nome}`}
          >
            <ExternalLink size={14} aria-hidden="true" />
            {assinando ? 'Conectando DocuSign…' : 'Assinar com DocuSign'}
          </button>
        )}
        {!temArquivoAnexado && !aprovado && tiposAssinaveis.includes(String(documento.tipo || '')) && (
          <p className="perfil-aluno-ajuda mb-0 text-muted" style={{ fontSize: '12px' }}>
            {['diretor', 'professor'].includes(perfil)
              ? 'Nenhum arquivo enviado ainda.'
              : 'Anexe o arquivo PDF do documento para habilitar a assinatura digital.'}
          </p>
        )}
        {integrado && documento.temArquivo && (
          <>
            <button type="button" className="perfil-aluno-botao perfil-aluno-botao-visualizar d-inline-flex align-items-center gap-1"
              onClick={() => setModalExpandido(true)} aria-label={`Expandir visualização de ${documento.nome}`}>
              <Maximize2 size={13} aria-hidden="true" /> Visualizar / Expandir
            </button>
            <button type="button" className="perfil-aluno-botao perfil-aluno-botao-visualizar"
              onClick={alternarPrevia} aria-expanded={previaAberta} aria-label={`Prévia de ${documento.nome}`}>
              {previaAberta ? 'Ocultar prévia' : 'Prévia rápida'}
            </button>
          </>
        )}
        {integrado && documento.temArquivo ? (
          <button type="button" className="perfil-aluno-botao perfil-aluno-botao-visualizar" disabled={baixando}
            onClick={baixar}>{baixando ? 'Baixando…' : 'Baixar PDF'}</button>
        ) : documento.url ? (
          <a className="perfil-aluno-botao perfil-aluno-botao-visualizar" href={documento.url} target="_blank" rel="noopener noreferrer"
            aria-label={`Visualizar ${documento.nome}`}>Visualizar</a>
        ) : (
          <button type="button" className="perfil-aluno-botao perfil-aluno-botao-visualizar" onClick={() => setVisualizando(!visualizando)}
            aria-expanded={visualizando} aria-controls={`documento-previa-${documento.id}`} aria-label={`Visualizar ${documento.nome}`}>Visualizar</button>
        )}
        {podeAvaliar && <>
          <button type="button" className="perfil-aluno-botao perfil-aluno-botao-primario" disabled={salvando || aprovado || pendencias.length > 0 || (!diretor && parecerAprovado) || (exigePdfOrientador && !temArquivoOrientador) || (exigePdfDirecao && !temArquivoDirecao)}
            onClick={() => atualizar({ tipo: 'aprovar' })} aria-label={`Aprovar ${documento.nome}`}>{!diretor && homologacaoFinal ? 'Aprovar parecer' : 'Aprovar'}</button>
          <button type="button" className="perfil-aluno-botao perfil-aluno-botao-perigo" disabled={salvando} onClick={() => setDecisao(devolvendo ? null : 'devolver')}
             aria-expanded={devolvendo} aria-controls={`documento-devolucao-${documento.id}`} aria-label={`Devolver ${documento.nome}`}>Devolver</button>
          {diretor && integrado && <button type="button" className="perfil-aluno-botao perfil-aluno-botao-perigo" disabled={salvando}
            aria-expanded={decisao === 'rejeitar'} onClick={() => setDecisao(decisao === 'rejeitar' ? null : 'rejeitar')}>Rejeitar definitivamente</button>}
        </>}
      </div>
      {podeAvaliar && exigePdfOrientador && !temArquivoOrientador && <p className="perfil-aluno-ajuda">Anexe um PDF revisado para habilitar a aprovação.</p>}
      {podeAvaliar && exigePdfDirecao && !temArquivoDirecao && <p className="perfil-aluno-ajuda">Anexe um PDF revisado para habilitar a aprovação.</p>}
      {diretor && !aprovado && pendencias.length > 0 && <p className="perfil-aluno-ajuda">A aprovação aguarda assinatura: {pendencias.map((parte) => assinaturaPartes[parte]).join(', ')}.</p>}
      {documento.estagioId && documento.podeAvaliar && ((diretor && !['RELATORIO_ESTAGIO', 'AVALIACAO_EMPRESA', 'CONTROLE_FREQUENCIA'].includes(documento.tipo)) || (perfil === 'professor'
        && ['TCE', 'PLANO_ATIVIDADES', 'RELATORIO_ESTAGIO'].includes(documento.tipo))) && <form className="mt-3" onSubmit={atualizarPdf}>
        <label className="d-block">{diretor ? 'Atualizar PDF' : 'Anexar PDF revisado'} (até 10 MB)
          <input className="form-control" type="file" accept="application/pdf,.pdf" required disabled={salvando}
            onChange={(evento) => setArquivoRevisado(evento.target.files?.[0] || null)} />
        </label>
        <button className="btn btn-outline-success mt-2" type="submit" disabled={!arquivoRevisado || salvando}>Enviar PDF</button>
      </form>}
      {previaAberta && documento.temArquivo && <div className="perfil-aluno-previa">
        <div className="d-flex justify-content-between align-items-center mb-2">
          <span className="small text-muted fw-semibold">Prévia rápida do documento:</span>
          <button
            type="button"
            className="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1"
            onClick={() => setModalExpandido(true)}
          >
            <Maximize2 size={13} aria-hidden="true" /> Expandir em tela cheia
          </button>
        </div>
        {previa?.url ? <iframe title={`PDF de ${documento.nome}`} src={previa.url} className="w-100 border-0"
          style={{ height: '60vh', minHeight: 320 }} />
          : previa?.erro ? <p role="alert">{previa.erro}</p> : <p role="status">Carregando PDF…</p>}
      </div>}
      {visualizando && !documento.url && <div id={`documento-previa-${documento.id}`} className="perfil-aluno-previa">
        <strong>{documento.nome}</strong>
        <p>{documento.descricao || 'Sem descrição cadastrada.'}</p>
        <p>O arquivo deste documento ainda não está disponível para visualização.</p>
      </div>}
      {podeAvaliar && decisao && <form key={decisao} id={`documento-devolucao-${documento.id}`} className="perfil-aluno-devolucao" onSubmit={(evento) => {
        evento.preventDefault();
        const dados = new FormData(evento.currentTarget);
        atualizar({ tipo: decisao, motivo: dados.get('motivo'), destinatario: dados.get('destinatario'), prazo: dados.get('prazo') || undefined });
      }}>
        {devolvendo && diretor && documento.estagioId && ['TCE', 'PLANO_ATIVIDADES', 'RELATORIO_ESTAGIO', 'AVALIACAO_EMPRESA', 'CONTROLE_FREQUENCIA'].includes(documento.tipo) && <label>Devolver para
          <select name="destinatario" className="form-select" defaultValue={['AVALIACAO_EMPRESA', 'CONTROLE_FREQUENCIA'].includes(documento.tipo) ? 'empresa' : 'aluno'}>
            {['TCE', 'PLANO_ATIVIDADES', 'AVALIACAO_EMPRESA', 'CONTROLE_FREQUENCIA'].includes(documento.tipo) && <option value="empresa">Empresa</option>}
            <option value="aluno">Aluno</option>
            {['TCE', 'PLANO_ATIVIDADES', 'RELATORIO_ESTAGIO'].includes(documento.tipo) && <option value="orientador">Professor orientador</option>}
          </select>
        </label>}
        {!devolvendo && <p>O envio será encerrado e o documento não poderá ser reenviado.</p>}
        <label>{devolvendo ? 'Instruções para correção' : 'Motivo da rejeição'} (mínimo de 10 caracteres)
          <textarea name="motivo" rows={3} required minLength={10} maxLength={2000} />
        </label>
        {devolvendo && integrado && <label>Prazo para reenvio (opcional)<input name="prazo" type="date" className="form-control" /></label>}
        <div className="perfil-aluno-acoes">
          <button type="submit" className="perfil-aluno-botao perfil-aluno-botao-perigo" disabled={salvando}>{devolvendo ? 'Confirmar devolução' : 'Confirmar rejeição'}</button>
          <button type="button" className="perfil-aluno-botao" onClick={() => setDecisao(null)}>Cancelar</button>
        </div>
      </form>}

      {modalExpandido && (
        <Modal show={modalExpandido} onHide={() => setModalExpandido(false)} size="xl" centered>
          <Modal.Header closeButton>
            <div className="d-flex align-items-center justify-content-between w-100 pe-3">
              <Modal.Title as="h5" className="mb-0 d-flex align-items-center gap-2">
                <FileText size={20} className="text-primary" />
                {documento.nome}
              </Modal.Title>
              <div className="d-flex align-items-center gap-2">
                {previa?.url && (
                  <a href={previa.url} target="_blank" rel="noopener noreferrer" className="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1">
                    <ExternalLink size={14} /> Abrir em nova aba
                  </a>
                )}
                <button type="button" className="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1" onClick={baixar} disabled={baixando}>
                  <Download size={14} /> {baixando ? 'Baixando…' : 'Baixar PDF'}
                </button>
              </div>
            </div>
          </Modal.Header>
          <Modal.Body className="p-0">
            {previa?.url ? (
              <iframe
                title={`Documento expandido: ${documento.nome}`}
                src={previa.url}
                className="w-100 border-0"
                style={{ height: '78vh' }}
              />
            ) : previa?.erro ? (
              <div className="p-4"><p className="text-danger mb-0">{previa.erro}</p></div>
            ) : (
              <div className="p-4 text-center"><p className="text-muted mb-0">Carregando PDF…</p></div>
            )}
          </Modal.Body>
          {podeAssinarDigitalmente && (
            <Modal.Footer className="d-flex align-items-center justify-content-between">
              <div className="small text-muted">
                Documento oficial aguardando sua assinatura digital.
              </div>
              <button
                type="button"
                className="btn btn-primary d-inline-flex align-items-center gap-2 fw-semibold"
                disabled={assinando}
                onClick={executarAssinaturaDocuSign}
                style={{ backgroundColor: '#1e3a8a', borderColor: '#1e3a8a' }}
              >
                <ExternalLink size={16} />
                {assinando ? 'Conectando DocuSign…' : 'Assinar com DocuSign'}
              </button>
            </Modal.Footer>
          )}
        </Modal>
      )}
    </li>
  );
}
