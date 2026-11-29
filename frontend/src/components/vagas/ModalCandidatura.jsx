import { useState } from 'react';
import { Link } from 'react-router-dom';
import Modal from 'react-bootstrap/Modal';
import { ArrowLeft, BriefcaseBusiness, CheckCircle2, FilePenLine, Pencil, Send, Sparkles, TriangleAlert } from 'lucide-react';
import Botao from "../Button/Button.jsx";
import LogoEmpresa from '../LogoEmpresa.jsx';
import StatusBadge from '../StatusBadge.jsx';
import HabilidadesBadges from '../aluno/HabilidadesBadges.jsx';
import ExperienciaPerfil from '../aluno/ExperienciaPerfil.jsx';
import FormacaoAluno from '../aluno/FormacaoAluno.jsx';
import useAuth from '../../hooks/useAuth.js';
import usePerfilAluno from '../../hooks/usePerfilAluno.js';
import { arquivosDaCandidatura, baixarAnexoCandidatura, dataBr, enviarCandidatura, mensagemApi } from '../../services/vagas.js';
import { lerAnexo } from '../../utils/anexosPerfil.js';
import { apresentarStatusCandidatura, carregarRascunho, salvarRascunho } from '../../utils/candidaturaAluno.js';
import './ModalDetalhesVaga.css';
import './ModalCandidatura.css';

export default function ModalCandidatura({ vaga, aoFechar, aoVoltar, candidaturaRegistrada, impedimento }) {
  const { user } = useAuth();
  const perfil = usePerfilAluno({ ativo: !candidaturaRegistrada });
  const [carta, setCarta] = useState(() => carregarRascunho(user.id, vaga.id));
  const [candidaturaEnviada, setCandidatura] = useState(null);
  const [curriculo, setCurriculo] = useState(null);
  const [enviando, setEnviando] = useState(false);
  const candidatura = candidaturaRegistrada || candidaturaEnviada;
  const dadosPerfil = candidatura ?? perfil;
  const status = apresentarStatusCandidatura(candidatura?.status);
  const [erro, setErro] = useState('');
  const encerrada = vaga.inscricoes_abertas === false || vaga.status === 'Encerrada';
  const formacao = candidatura?.formacao ?? perfil.formacao;
  const bloqueado = Boolean(encerrada || impedimento || enviando || perfil.carregando || perfil.erro);
  const curriculoObrigatorio = vaga.curriculo_obrigatorio === true;
  const faltaCurriculo = curriculoObrigatorio && !curriculo;

  function editarCarta(evento) {
    const valor = evento.target.value;
    setCarta(valor);
    try {
      salvarRascunho(user.id, vaga.id, valor);
      setErro('');
    } catch {
      setErro('Não foi possível guardar o rascunho neste navegador.');
    }
  }

  async function confirmar(evento) {
    evento.preventDefault();
    if (bloqueado || candidatura || !carta.trim() || faltaCurriculo) return;
    if (curriculo && (!/\.pdf$/i.test(curriculo.name) || curriculo.size > 5 * 1024 * 1024 || !curriculo.size)) {
      setErro('Selecione um PDF não vazio de até 5 MB.');
      return;
    }
    setErro('');
    setEnviando(true);
    try {
      const arquivos = await Promise.all(perfil.anexos.map(async (anexo) => ({
        nome: anexo.nome, arquivo: await lerAnexo(user.id, anexo),
      })));
      setCandidatura(await enviarCandidatura(vaga.id, carta, curriculo, perfil, arquivos));
      try { salvarRascunho(user.id, vaga.id, ''); } catch { /* O envio já foi concluído. */ }
    } catch (error) {
      setErro(error.status === 409 ? 'Você já se candidatou a esta vaga. Consulte Minhas candidaturas.'
        : error.status === 404 ? 'Esta vaga não está mais disponível.' : mensagemApi(error));
    } finally {
      setEnviando(false);
    }
  }

  const editarPerfil = (secao) => `/sage/aluno/perfil?vaga=${encodeURIComponent(vaga.id)}#${secao}`;

  return (
    <Modal show onHide={() => !enviando && aoFechar()} centered scrollable dialogClassName="candidatura-dialog" aria-labelledby="candidatura-titulo">
      <Modal.Header closeButton={!enviando} closeLabel="Fechar candidatura">
        <div className="candidatura-identidade">
          <div className="modal-detalhes-logo"><LogoEmpresa empresa={vaga.empresa} logoEmpresa={vaga.logoEmpresa} tamanho={52} /></div>
          <div>
            <p className="candidatura-etapa">{candidaturaRegistrada ? 'Detalhes da candidatura' : candidatura ? 'Inscrição realizada' : 'Sua candidatura'}</p>
            <h2 id="candidatura-titulo">{vaga.titulo}</h2>
            <p className="modal-detalhes-empresa">{vaga.empresa}</p>
          </div>
        </div>
      </Modal.Header>
      <Modal.Body>
        {candidaturaRegistrada ? <div className="candidatura-resumo-inscricao">
          <div><span>Data da inscrição</span><strong>{dataBr(candidatura.dataInscricao)}</strong></div>
          <div><span>Status da candidatura</span><StatusBadge status={status.texto} variante={status.variante} /></div>
          <p>Estas são as informações enviadas na sua inscrição.</p>
        </div> : candidatura ? (
          <div className="candidatura-sucesso" role="status">
            <CheckCircle2 size={24} aria-hidden="true" />
            <div><strong>Candidatura enviada!</strong><p>Inscrição em {dataBr(candidatura.dataInscricao)}. Confira abaixo as informações registradas.</p></div>
          </div>
        ) : <p className="candidatura-introducao">Confira os dados do seu perfil antes de enviar. A empresa poderá consultar sua formação, seu telefone e sua foto de perfil.</p>}
        {encerrada && !candidatura && <div className="alert alert-warning" role="alert">As inscrições desta vaga estão encerradas.</div>}
        {impedimento && !candidatura && <div className="alert alert-warning" role="status">{impedimento}</div>}
        {erro && <div className="alert alert-danger" role="alert">{erro}</div>}
        {!candidatura && perfil.carregando && <p role="status">Carregando seu perfil…</p>}
        {!candidatura && perfil.erro && <p className="alert alert-danger" role="alert">{mensagemApi(perfil.erro)}{' '}
          <button type="button" className="btn btn-link" onClick={perfil.recarregar}>Recarregar perfil</button>
        </p>}
        <form id="form-candidatura" onSubmit={confirmar}>
          <section className="candidatura-card" aria-labelledby="carta-titulo">
            <h3 id="carta-titulo"><FilePenLine size={20} aria-hidden="true" /> Carta de apresentação</h3>
            {candidatura ? <p className="candidatura-carta-enviada">{candidatura.cartaApresentacao}</p> : <>
              <label htmlFor="carta-apresentacao">Conte por que você se interessa pela vaga e como pode contribuir.</label>
              <textarea id="carta-apresentacao" value={carta} onChange={editarCarta} required maxLength={2000} rows={6}
                placeholder="Olá! Tenho interesse nesta oportunidade porque…" aria-describedby="carta-ajuda" disabled={bloqueado} />
              <div id="carta-ajuda" className="candidatura-ajuda"><span>Esta carta é específica para esta vaga.</span><span>{carta.length}/2.000</span></div>
            </>}
          </section>
          <div className="candidatura-perfil-grid">
            <FormacaoAluno formacao={formacao} nivel={3} acaoCorrecao={!candidatura && !enviando &&
              <Link to={editarPerfil('formacao')} className="formacao-aluno-correcao"><TriangleAlert size={15} aria-hidden="true" /> Dados incorretos? Solicite correção ao Núcleo de Estágio</Link>} />
            <section className="candidatura-card" aria-labelledby="habilidades-titulo">
              <div className="candidatura-card-topo">
                <h3 id="habilidades-titulo"><Sparkles size={20} aria-hidden="true" /> Habilidades</h3>
                {!candidatura && !enviando && <Link to={editarPerfil('habilidades')} className="candidatura-editar" aria-label="Editar habilidades no perfil"><Pencil size={14} aria-hidden="true" /> Editar</Link>}
              </div>
              {dadosPerfil.resumo && <><p className="candidatura-dado-principal">Resumo profissional</p><p className="experiencia-perfil-texto">{dadosPerfil.resumo}</p></>}
              <HabilidadesBadges habilidades={dadosPerfil.habilidades} />
              <small>{candidatura ? 'Habilidades na data da inscrição' : 'Informações do seu perfil'}</small>
            </section>
          </div>
          <section className="candidatura-card mt-3" aria-labelledby="candidatura-experiencia-titulo">
            <div className="candidatura-card-topo">
              <h3 id="candidatura-experiencia-titulo"><BriefcaseBusiness size={20} aria-hidden="true" /> Experiência prévia</h3>
              {!candidatura && !enviando && <Link to={editarPerfil('experiencia')} className="candidatura-editar" aria-label="Editar experiência e anexos no perfil"><Pencil size={14} aria-hidden="true" /> Editar</Link>}
            </div>
            <ExperienciaPerfil experiencia={dadosPerfil.experiencia}
              anexos={candidatura ? arquivosDaCandidatura(candidatura) : perfil.anexos}
              usuarioId={user.id} aoBaixar={candidatura ? baixarAnexoCandidatura : undefined}>
              {!candidatura && <div className="mt-2">
                 <label htmlFor="curriculo-candidatura">Currículo {curriculoObrigatorio ? 'obrigatório' : 'opcional'} (PDF de até 5 MB)</label>
                 <input id="curriculo-candidatura" className="form-control" type="file" accept=".pdf,application/pdf" required={curriculoObrigatorio}
                  disabled={bloqueado} onChange={(evento) => setCurriculo(evento.target.files[0] || null)} />
              </div>}
            </ExperienciaPerfil>
             <small>{candidatura ? 'Experiência e arquivos enviados na data da inscrição' : 'A experiência e os arquivos do perfil serão enviados com a candidatura.'}</small>
          </section>
        </form>
      </Modal.Body>
      <Modal.Footer>
        {aoVoltar && <Botao tipo="botao-acao-contorno" className="gap-2" onClick={aoVoltar} disabled={enviando}><ArrowLeft size={16} aria-hidden="true" /> Voltar à vaga</Botao>}
        {candidaturaRegistrada ? <Botao tipo="botao-sage-verde" onClick={aoFechar}>Fechar</Botao>
          : candidatura ? <Link to="/sage/aluno/candidaturas" className="botao-sage-verde">Minhas candidaturas</Link>
           : <Botao tipo="botao-sage-verde" className="gap-2" form="form-candidatura" type="submit" disabled={bloqueado || !carta.trim() || faltaCurriculo}><Send size={16} aria-hidden="true" /> {enviando ? 'Enviando…' : 'Enviar candidatura'}</Botao>}
      </Modal.Footer>
    </Modal>
  );
}
