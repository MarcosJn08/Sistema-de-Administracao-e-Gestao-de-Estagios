import useAuth from '../hooks/useAuth.js';
import { useEffect, useRef, useState } from 'react';
import { Link, useLocation, useNavigate, useSearchParams } from 'react-router-dom';
import { ArrowLeft, Bookmark, BriefcaseBusiness, Save, Send, Sparkles, UserRound } from 'lucide-react';
import Header from '../components/Header.jsx';
import Footer from '../components/Footer.jsx';
import Botao from "../components/Button/Button.jsx";
import SeletorHabilidades from '../components/aluno/SeletorHabilidades.jsx';
import AnexosPerfil from '../components/aluno/AnexosPerfil.jsx';
import FormacaoAluno from '../components/aluno/FormacaoAluno.jsx';
import SolicitarCorrecaoAcademica from '../components/aluno/SolicitarCorrecaoAcademica.jsx';
import { lerFotoPerfil } from '../utils/fotoPerfil.js';
import { habilidadesPredefinidas, separarHabilidades } from '../data/habilidades.js';
import { guardarAnexos } from '../utils/anexosPerfil.js';
import usePerfilAluno from '../hooks/usePerfilAluno.js';
import { eventoPerfilAluno, salvarPerfilAluno } from '../utils/candidaturaAluno.js';
import { mensagemApi } from '../services/vagas.js';
import { mascararCampoAluno, validarCamposAluno } from '../utils/camposAluno.js';
import api from '../services/api.js';
import { Modal } from 'react-bootstrap';
import '../components/vagas/ModalCandidatura.css';
import './PerfilAluno.css';

const etapasMatricula = ['dados-complementares', 'endereco', 'ficha-matricula'];

const ufs = 'AC AL AP AM BA CE DF ES GO MA MT MS MG PA PB PR PE PI RJ RN RS RO RR SC SP SE TO'.split(' ');
const opcoesFicha = { uf: ufs, uf_naturalidade: ufs, sexo: ['Feminino', 'Masculino', 'Intersexo', 'Não informado'], estado_civil: ['Solteiro(a)', 'Casado(a)', 'Divorciado(a)', 'Viúvo(a)', 'União estável', 'Separado(a)'], turno: ['Matutino', 'Vespertino', 'Noturno', 'Integral'] };

function PerfilAluno({ user, perfilInicial }) {
  const [perfil, setPerfil] = useState(perfilInicial);
  const [selecionadas, setSelecionadas] = useState(() => separarHabilidades(perfil.habilidades).selecionadas);
  const [habilidades, setHabilidades] = useState(() => separarHabilidades(perfil.habilidades).outras);
  const [anexando, setAnexando] = useState(false);
  const [carregandoFoto, setCarregandoFoto] = useState(false);
  const [erroFoto, setErroFoto] = useState('');
  const [erroAnexo, setErroAnexo] = useState('');
  const [erro, setErro] = useState('');
  const [errosCampo, setErrosCampo] = useState({});
  const [secaoStatus, setSecaoStatus] = useState({});
  const [salvandoSecao, setSalvandoSecao] = useState('');
  const [salvo, setSalvo] = useState(false);
  const [salvando, setSalvando] = useState(false);
  const mensagemSucessoRef = useRef(null);
  const [params] = useSearchParams();
  const { hash, pathname, search } = useLocation();
  const navigate = useNavigate();
  const vagaId = params.get('vaga');
  const vaga = /^\d+$/.test(vagaId ?? '');
  const retorno = vaga ? `/sage/vagas/${vagaId}/candidatura` : '/sage/aluno';
  const modalAberto = etapasMatricula.includes(hash.slice(1)) ? hash.slice(1) : '';
  const [previa, setPrevia] = useState('');
  const [gerandoPrevia, setGerandoPrevia] = useState(false);
  useEffect(() => () => { if (previa) URL.revokeObjectURL(previa); }, [previa]);
  const [dadosFicha, setDadosFicha] = useState({});
  const [arquivoFicha, setArquivoFicha] = useState(null);
  const [enviandoFicha, setEnviandoFicha] = useState(false);
  const [ficha, setFicha] = useState(null);
  const [institucional, setInstitucional] = useState(null);
  const [statusFicha, setStatusFicha] = useState('');
  const [erroFicha, setErroFicha] = useState(null);
  const [revisaoFicha, setRevisaoFicha] = useState(0);
  const [checklist, setChecklist] = useState(null);
  const fichaCarregada = Boolean(checklist);
  useEffect(() => {
    const etapa = hash.slice(1);
    if (etapa && !etapasMatricula.includes(etapa)) {
      const frame = requestAnimationFrame(() => document.getElementById(etapa)?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
      return () => cancelAnimationFrame(frame);
    }
  }, [hash, fichaCarregada]);

  useEffect(() => {
    const controller = new AbortController();
    const consultarFicha = () => api.get('/aluno/ficha-matricula', { signal: controller.signal });
    consultarFicha().then(({ data }) => {
      if (controller.signal.aborted) return;
      setDadosFicha(data.data.perfil);
      setInstitucional(data.data.institucional);
      setFicha(data.data.ficha);
      setChecklist(data.data.checklist);
      setErroFicha(null);
    }).catch((error) => { if (!controller.signal.aborted) setErroFicha(error); });
    const atualizarSituacao = () => consultarFicha()
      .then(({ data }) => {
        if (controller.signal.aborted) return;
        setFicha(data.data.ficha);
        setChecklist(data.data.checklist);
      })
      .catch(() => {});
    window.addEventListener('focus', atualizarSituacao);
    return () => { controller.abort(); window.removeEventListener('focus', atualizarSituacao); };
  }, [revisaoFicha]);

  function atualizarFicha(evento) {
    const { name, value } = evento.target;
    const filtrado = name === 'cep' ? value.replace(/\D/g, '').slice(0, 8).replace(/^(\d{5})(\d)/, '$1-$2') : ['telefone', 'telefone_fixo'].includes(name) ? mascararCampoAluno(name, value) : name === 'identidade' ? value.replace(/[^0-9xX.-]/g, '').toUpperCase().slice(0, 20) : name === 'numero' ? value.replace(/[^0-9a-zA-Z/ -]/g, '').slice(0, 15) : name === 'orgao_expedidor' ? value.replace(/[^a-zA-Z/ -]/g, '').toUpperCase().slice(0, 20) : value;
    limparErroCampo(name);
    setDadosFicha((atual) => ({ ...atual, [name]: filtrado, ...(name === 'tipo_curso' ? { serie_modulo_periodo: '' } : {}) }));
    setSalvo(false);
  }

  async function visualizarFicha(gerado) {
    setGerandoPrevia(true);
    try {
      setStatusFicha('');
      const endpoint = gerado ? '/aluno/ficha-matricula/pdf' : '/aluno/ficha-matricula/arquivo';
      const { data } = await api.get(endpoint, { responseType: 'blob' });
      setPrevia(URL.createObjectURL(data));
    } catch (error) { setStatusFicha(error.message); }
    finally { setGerandoPrevia(false); }
  }

  function limparErroCampo(campo) {
    setErrosCampo((atuais) => ({ ...atuais, [campo]: undefined }));
  }

  function feedbackCampo(campo) {
    return errosCampo[campo] && <small id={`erro-perfil-${campo}`} className="text-danger d-block" role="alert">{errosCampo[campo]}</small>;
  }

  function propsCampo(campo, classe) {
    return { className: `${classe}${errosCampo[campo] ? ' is-invalid' : ''}`, 'aria-invalid': Boolean(errosCampo[campo]),
      'aria-describedby': errosCampo[campo] ? `erro-perfil-${campo}` : undefined };
  }

  function campoFicha(campo, rotulo, prefixo) {
    const id = `${prefixo}-${campo}`;
    const opcoes = campo === 'tipo_curso' ? ['Técnico', 'Superior'] : campo === 'serie_modulo_periodo' ? Array.from({ length: dadosFicha.tipo_curso === 'Técnico' ? 4 : 12 }, (_, i) => String(i + 1)) : opcoesFicha[campo];
    const exemplos = { naturalidade: 'Ex.: Almenara', filiacao: 'Nome da mãe e/ou do pai', identidade: 'Ex.: MG12345678', orgao_expedidor: 'Ex.: SSP', telefone_fixo: '(33) 3333-3333', logradouro: 'Ex.: Rua das Flores', numero: 'Ex.: 123', complemento: 'Ex.: Apartamento 2', bairro: 'Ex.: Centro', cidade: 'Ex.: Almenara', cep: '39890-000' };
    return (
      <div className="perfil-ficha-campo" key={campo}>
        <label htmlFor={id}>{rotulo}</label>
        {opcoes ? (
          <select id={id} name={campo} disabled={campo === 'serie_modulo_periodo' && !dadosFicha.tipo_curso}
            {...propsCampo(campo, 'form-select')} value={dadosFicha[campo] || ''} onChange={atualizarFicha}>
            <option value="">Selecione</option>
            {opcoes.map((opcao) => <option key={opcao} value={opcao}>{opcao}</option>)}
          </select>
        ) : (
          <input id={id} name={campo} type={campo === 'data_nascimento' ? 'date' : campo === 'telefone_fixo' ? 'tel' : 'text'}
            maxLength={({ cep: 9, telefone_fixo: 14, identidade: 20, orgao_expedidor: 20, numero: 15 })[campo] ?? 255}
            max={campo === 'data_nascimento' ? new Date().toISOString().slice(0, 10) : undefined}
            inputMode={['cep', 'telefone_fixo'].includes(campo) ? 'numeric' : undefined}
            placeholder={exemplos[campo]} {...propsCampo(campo, 'form-control')}
            value={dadosFicha[campo] || ''} onChange={atualizarFicha} />
        )}
        {feedbackCampo(campo)}
      </div>
    );
  }

  async function salvarArea(area) {
    setSalvandoSecao(area);
    setSecaoStatus((atual) => ({ ...atual, [area]: '' }));
    try {
      const campos = area === 'endereco'
        ? ['logradouro', 'numero', 'complemento', 'bairro', 'cidade', 'uf', 'cep']
        : ['naturalidade', 'uf_naturalidade', 'data_nascimento', 'filiacao', 'estado_civil', 'sexo', 'identidade', 'orgao_expedidor', 'telefone', 'telefone_fixo'];
      const dados = Object.fromEntries(campos.map((campo) => [campo, dadosFicha[campo] || null]));
      const erros = validarCamposAluno(dados);
      if (Object.keys(erros).length) {
        setErrosCampo((atuais) => ({ ...atuais, ...erros }));
        return;
      }
      const { data } = await api.patch('/aluno/ficha-matricula', dados);
      setChecklist(data.data.checklist);
      setFicha(data.data.ficha);
      setSecaoStatus((atual) => ({ ...atual, [area]: 'Alterações salvas.' }));
      window.dispatchEvent(new Event(eventoPerfilAluno));
      abrirSecao('');
    } catch (error) {
      const detalhes = Object.fromEntries(Object.entries(error.errors || {}).map(([campo, mensagens]) => [campo, [].concat(mensagens).join(' ')]));
      setErrosCampo((atuais) => ({ ...atuais, ...detalhes }));
      setSecaoStatus((atual) => ({ ...atual, [area]: Object.keys(detalhes).length ? 'Confira os campos destacados.' : error.message }));
    }
    finally { setSalvandoSecao(''); }
  }

  function botaoSalvarArea(area) {
    return <div className="mt-3"><Botao tipo="botao-sage-verde" type="button" disabled={Boolean(salvandoSecao) || anexando || carregandoFoto} onClick={() => salvarArea(area)}><Save size={16} aria-hidden="true" /> {salvandoSecao === area ? 'Salvando…' : 'Salvar alterações'}</Botao>{secaoStatus[area] && <p className="mt-2" role="status">{secaoStatus[area]}</p>}</div>;
  }

  function abrirSecao(area) {
    navigate({ pathname, search, hash: area ? `#${area}` : '' }, { replace: true });
  }

  function modalSecao(area, titulo, conteudo) {
    return <Modal show={modalAberto === area} onHide={() => abrirSecao('')} size="lg" centered scrollable className="modal-perfil-secao" aria-labelledby={`modal-perfil-${area}-titulo`}>
      <Modal.Header closeButton><Modal.Title id={`modal-perfil-${area}-titulo`}>{titulo}</Modal.Title></Modal.Header>
      <Modal.Body>{conteudo}</Modal.Body>
    </Modal>;
  }

  async function encaminharFicha() {
    setEnviandoFicha(true);
    setStatusFicha('');
    try {
      if (arquivoFicha) {
        const formulario = new FormData();
        formulario.append('arquivo', arquivoFicha);
        const { data } = await api.post('/aluno/ficha-matricula', formulario);
        setFicha(data.data);
        setArquivoFicha(null);
      }
      const { data } = await api.post('/aluno/ficha-matricula/enviar');
      setFicha(data.data);
      setStatusFicha('Ficha encaminhada para análise.');
    } catch (error) {
      setStatusFicha(Object.values(error.errors || {}).flat().join(' ') || error.message);
    } finally { setEnviandoFicha(false); }
  }

  const fichaAprovada = ficha?.status === 'DEFERIDO';
  const podeAnexarFicha = !fichaAprovada && !['EM_ANALISE', 'REJEITADO'].includes(ficha?.status);

  function atualizarPessoal(evento) {
    const { name, value } = evento.target;
    setPerfil((atual) => ({ ...atual, [name]: name === 'telefone' ? mascararCampoAluno(name, value) : value }));
    setSalvo(false);
  }

  async function alterarFoto(evento) {
    const arquivo = evento.target.files?.[0];
    evento.target.value = '';
    if (!arquivo) return;
    setCarregandoFoto(true);
    setErroFoto('');
    try {
      const foto = await lerFotoPerfil(arquivo);
      setPerfil((atual) => ({ ...atual, foto }));
      setSalvo(false);
    } catch (error) { setErroFoto(error.message); }
    finally { setCarregandoFoto(false); }
  }

  async function salvar(evento) {
    evento.preventDefault();
    if (anexando || carregandoFoto || salvando) return;
    setSalvando(true);
    setErro('');
    try {
      const atualizado = await salvarPerfilAluno(user.id, { ...perfil, habilidades: [...selecionadas, ...habilidades.split(/[,;\n]/)] });
      setPerfil(atualizado);
      const separadas = separarHabilidades(atualizado.habilidades);
      setSelecionadas(separadas.selecionadas);
      setHabilidades(separadas.outras);
      setErro('');
      setSalvo(true);
      if (vaga) {
        navigate(retorno);
      } else {
        requestAnimationFrame(() => {
          const mensagem = mensagemSucessoRef.current;
          if (!mensagem) return;
          mensagem.focus({ preventScroll: true });
          mensagem.scrollIntoView({
            behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth',
            block: 'start',
          });
        });
      }
    } catch (error) {
      setErro(error.name === 'QuotaExceededError' || error.name === 'SecurityError'
        ? 'Não foi possível atualizar a lista local de anexos. Verifique o armazenamento do navegador e tente novamente.' : mensagemApi(error));
    } finally {
      setSalvando(false);
    }
  }

  async function anexar(evento) {
    const arquivos = Array.from(evento.target.files || []);
    evento.target.value = '';
    if (!arquivos.length) return;
    setAnexando(true);
    setErroAnexo('');
    try {
      const adicionados = await guardarAnexos(user.id, arquivos, perfil.anexos);
      setPerfil((atual) => ({ ...atual, anexos: [...atual.anexos, ...adicionados] }));
      setSalvo(false);
    } catch (error) { setErroAnexo(error.message); }
    finally { setAnexando(false); }
  }

  return (
    <div className="perfil-aluno-pagina d-flex flex-column min-vh-100">
      <Header />
      <main className="perfil-aluno-edicao flex-grow-1">
        <Link to={retorno} className="perfil-aluno-voltar"><ArrowLeft size={16} aria-hidden="true" /> {vaga ? 'Voltar à candidatura' : 'Voltar ao dashboard'}</Link>
        <h1>Meu perfil</h1>
        <p className="perfil-aluno-descricao">Atualize seu portfólio para as candidaturas e preencha os dados da ficha de matrícula de estágio.</p>
        {vaga && <div className="alert alert-info">Ao salvar, você voltará à candidatura. O rascunho da carta fica neste navegador.</div>}
        <div className="perfil-aluno-identidade">
          <strong>{perfil.nome ?? user.name}</strong>
          <span>{perfil.formacao.email}{perfil.formacao.matricula && ` · Matrícula ${perfil.formacao.matricula}`}{institucional?.cpf && ` · CPF ${institucional.cpf}`}</span>
        </div>
        {!vaga && <nav className="perfil-aluno-atalhos" aria-label="Atalhos do aluno">
          <Link to="/sage/aluno/vagas-salvas"><Bookmark size={17} aria-hidden="true" /> Vagas salvas</Link>
          <Link to="/sage/aluno/candidaturas"><Send size={17} aria-hidden="true" /> Minhas candidaturas</Link>
          <Link to="/sage/aluno/estagios"><BriefcaseBusiness size={17} aria-hidden="true" /> Meus estágios</Link>
        </nav>}
        {erro && <div className="alert alert-danger" role="alert">{erro}</div>}
        {perfil.pendenteSincronizacao && <p className="alert alert-info">Seu telefone ou sua foto ainda estão só neste navegador. Salve o perfil para vinculá-los à sua conta.</p>}
        {salvo && <div ref={mensagemSucessoRef} className="alert alert-success perfil-aluno-sucesso" role="status" tabIndex={-1}>Perfil atualizado com sucesso.</div>}
        <form onSubmit={salvar}>
          <section id="dados-pessoais" className="candidatura-card" aria-labelledby="perfil-pessoais-titulo">
            <h2 id="perfil-pessoais-titulo"><UserRound size={21} aria-hidden="true" /> Dados pessoais (opcional)</h2>
            <p>Você pode editar os dados abaixo. O e-mail institucional permanece vinculado ao registro acadêmico.</p>
            <div className="perfil-aluno-foto">
              <div className="perfil-aluno-foto-previa">{perfil.foto ? <img src={perfil.foto} alt="Sua foto de perfil" /> : <UserRound size={36} aria-hidden="true" />}</div>
              <div>
                <label htmlFor="perfil-foto">Foto de perfil</label>
                <input id="perfil-foto" type="file" className={`form-control${erroFoto ? ' is-invalid' : ''}`} aria-invalid={Boolean(erroFoto)} accept="image/png,image/jpeg,image/webp" onChange={alterarFoto} disabled={carregandoFoto} aria-describedby="perfil-foto-ajuda" />
                <p id="perfil-foto-ajuda">PNG, JPG ou WebP de até 500 KB. Salve o perfil para confirmar.</p>
                {perfil.foto && <button type="button" className="formacao-aluno-correcao" disabled={carregandoFoto} onClick={() => { setPerfil((atual) => ({ ...atual, foto: '' })); setSalvo(false); }}>Remover foto</button>}
              </div>
            </div>
            {carregandoFoto && <p role="status">Carregando foto…</p>}
            {erroFoto && <p className="text-danger" role="alert">{erroFoto}</p>}
            <label htmlFor="perfil-telefone">Telefone de contato / WhatsApp</label>
            <input id="perfil-telefone" name="telefone" type="tel" autoComplete="tel" className="form-control" maxLength={25} value={perfil.telefone} onChange={atualizarPessoal} placeholder="(33) 99999-9999" />
            <p className="mt-2 mb-0">Empresas às quais você se candidatou podem ver seu telefone de contato e sua foto atuais. Seu endereço e os demais dados da ficha não são compartilhados.</p>
          </section>
          <FormacaoAluno id="formacao" formacao={{ ...perfil.formacao, instituicao: institucional?.instituicao ?? perfil.formacao.instituicao }} acaoCorrecao={<SolicitarCorrecaoAcademica />} />
          {checklist && <>
          {modalSecao('dados-complementares', 'Dados para matrícula de estágio', <>
          <section id="dados-complementares" className="candidatura-card">
            <h2>Dados para matrícula de estágio</h2>
            <p>Seus dados institucionais são apresentados acima. Preencha as informações pessoais que faltam.</p>
            <fieldset className="perfil-ficha-campos" disabled={fichaAprovada || Boolean(salvandoSecao)}>{[
              ['naturalidade', 'Naturalidade'], ['uf_naturalidade', 'UF de nascimento'], ['data_nascimento', 'Data de nascimento'],
              ['filiacao', 'Filiação'], ['estado_civil', 'Estado civil'], ['sexo', 'Sexo'], ['identidade', 'Identidade nº'],
              ['orgao_expedidor', 'Órgão expedidor'], ['telefone', 'Telefone para a ficha'], ['telefone_fixo', 'Telefone fixo'],
            ].map(([campo, rotulo]) => campoFicha(campo, rotulo, "ficha"))}</fieldset>
            <p className="mt-3 mb-0">Curso: {dadosFicha.tipo_curso || 'Não informado'} · Semestre: {dadosFicha.serie_modulo_periodo || 'Não informado'} · Turno: {dadosFicha.turno || 'Não informado'}. Para corrigir esses dados, procure o Núcleo de Estágio.</p>
            {!fichaAprovada && botaoSalvarArea('dados-complementares')}
          </section>
          </>)}
          {modalSecao('endereco', 'Endereço residencial', <>
          <section id="endereco" className="candidatura-card">
            <h2>Endereço residencial</h2>
            <fieldset className="perfil-ficha-campos" disabled={fichaAprovada || Boolean(salvandoSecao)}>{[
              ['logradouro', 'Rua / avenida'], ['numero', 'Número'], ['complemento', 'Complemento'],
              ['bairro', 'Bairro'], ['cidade', 'Cidade'], ['uf', 'UF'], ['cep', 'CEP'],
            ].map(([campo, rotulo]) => campoFicha(campo, rotulo, "ficha"))}</fieldset>
            {!fichaAprovada && botaoSalvarArea('endereco')}
          </section>
          </>)}
          </>}
          <section id="habilidades" className="candidatura-card" aria-labelledby="perfil-habilidades-titulo">
            <h2 id="perfil-habilidades-titulo"><Sparkles size={21} aria-hidden="true" /> Habilidades</h2>
            <label htmlFor="perfil-resumo">Resumo profissional</label>
            <textarea id="perfil-resumo" name="resumo" rows={3} maxLength={1000} value={perfil.resumo} onChange={atualizarPessoal} placeholder="Conte sobre seus interesses profissionais e principais competências." />
            <p>Selecione suas habilidades:</p>
            <SeletorHabilidades habilidades={habilidadesPredefinidas} selecionadas={selecionadas} aoAlternar={(habilidade) => {
              setSelecionadas((atuais) => atuais.includes(habilidade) ? atuais.filter((item) => item !== habilidade) : [...atuais, habilidade]);
              setSalvo(false);
            }} />
            <label htmlFor="perfil-habilidades">Outras habilidades</label>
            <textarea id="perfil-habilidades" rows={4} maxLength={1000} value={habilidades} autoFocus={hash === '#habilidades'}
              onChange={(evento) => { setHabilidades(evento.target.value); setSalvo(false); }}
              placeholder="Adicione habilidades que não aparecem nas opções acima" aria-describedby="perfil-habilidades-ajuda" />
            <p id="perfil-habilidades-ajuda" className="mt-2 mb-0">Separe por vírgula ou por linha. As opções selecionadas e as adicionais serão incluídas nas próximas candidaturas.</p>
          </section>
          <section id="experiencia" className="candidatura-card" aria-labelledby="perfil-experiencia-titulo">
            <h2 id="perfil-experiencia-titulo"><BriefcaseBusiness size={21} aria-hidden="true" /> Experiência prévia</h2>
            <label htmlFor="perfil-experiencia">Conte sobre suas experiências</label>
            <textarea id="perfil-experiencia" rows={5} maxLength={3000} value={perfil.experiencia} autoFocus={hash === '#experiencia'}
              onChange={(evento) => { setPerfil({ ...perfil, experiencia: evento.target.value }); setSalvo(false); }}
              placeholder="Inclua estágios, projetos acadêmicos, monitorias, trabalhos voluntários ou outras experiências. Este campo é opcional." />
            <label htmlFor="perfil-anexos">Arquivos anexados</label>
            <input id="perfil-anexos" className={`form-control${erroAnexo ? ' is-invalid' : ''}`} aria-invalid={Boolean(erroAnexo)} type="file" multiple accept=".pdf,.png,.jpg,.jpeg" onChange={anexar} disabled={anexando} aria-describedby="perfil-anexos-ajuda" />
            <p id="perfil-anexos-ajuda" className="mt-2">Anexe certificados e comprovantes. Até 5 arquivos PDF, PNG ou JPG de 5 MB cada. Até o envio da candidatura, os anexos ficam só neste navegador.</p>
            {anexando && <p role="status">Preparando anexos…</p>}
            {erroAnexo && <p className="text-danger" role="alert">{erroAnexo}</p>}
            <AnexosPerfil anexos={perfil.anexos} usuarioId={user.id} desabilitado={anexando} aoRemover={(id) => {
              setPerfil((atual) => ({ ...atual, anexos: atual.anexos.filter((anexo) => anexo.id !== id) }));
              setSalvo(false);
            }} />
          </section>
          {!checklist && (erroFicha ? <p role="alert">{mensagemApi(erroFicha)} <button type="button" className="btn btn-link" onClick={() => { setErroFicha(null); setRevisaoFicha((valor) => valor + 1); }}>Tentar novamente</button></p> : <p role="status">Carregando ficha de matrícula…</p>)}
          {checklist && <>
          <div className="perfil-aluno-secoes" aria-label="Etapas da matrícula de estágio">
            {[['dados-complementares', 'Dados para matrícula de estágio', 'Informações pessoais da ficha'], ['endereco', 'Endereço residencial', 'Local de residência'], ['ficha-matricula', 'Ficha de matrícula', 'Documento e encaminhamento ao diretor']].map(([id, titulo, detalhe]) => (
              <button key={id} type="button" className="perfil-aluno-secao" onClick={() => abrirSecao(id)}>
                <strong>{titulo}</strong><span>{detalhe}</span>
                <span className="perfil-aluno-secao-acao">{checklist.etapas.find((etapa) => etapa.id === id)?.concluida ? 'Concluído · Abrir' : 'Abrir'}</span>
              </button>
            ))}
          </div>
          {modalSecao('ficha-matricula', 'Ficha de matrícula de estágio', <section id="ficha-matricula" className="candidatura-card">
            <h2>Ficha de matrícula de estágio</h2>
            <div className={`alert ${fichaAprovada ? 'alert-success' : ficha?.status === 'NECESSITA_AJUSTES' ? 'alert-danger' : 'alert-light'}`} role="status">
              <strong>Situação:</strong> {({ PENDENTE: 'Aguardando encaminhamento', EM_ANALISE: 'Em análise', DEFERIDO: 'Aprovada', NECESSITA_AJUSTES: 'Devolvida para correção', REJEITADO: 'Rejeitada' })[ficha?.status] || 'Não enviada'}
              {ficha?.status === 'REJEITADO' && <p className="mt-2 mb-0"><strong>Motivo da rejeição:</strong> {ficha.observacoes}</p>}
              {ficha?.status === 'NECESSITA_AJUSTES' && <>
                <p className="mt-2 mb-1"><strong>O que corrigir:</strong> {ficha.observacoes}</p>
                <p className="mb-0">Faça as alterações, escolha o PDF corrigido e encaminhe novamente ao diretor.</p>
              </>}
            </div>
            <div className="d-flex gap-2 flex-wrap">
              {ficha && <button type="button" className="botao-acao-contorno" disabled={gerandoPrevia} onClick={() => visualizarFicha(false)}>Visualizar documento</button>}
              <button type="button" className="botao-sage-verde" disabled={gerandoPrevia} onClick={() => visualizarFicha(true)}>{gerandoPrevia ? 'Carregando…' : 'Gerar PDF'}</button>
            </div>
            {podeAnexarFicha && <>
              <label htmlFor="ficha-arquivo">Enviar documento (PDF, até 10 MB)</label>
              <input id="ficha-arquivo" type="file" accept="application/pdf" className="form-control" disabled={enviandoFicha}
                onChange={(evento) => { setArquivoFicha(evento.target.files?.[0] || null); evento.target.value = ''; }} />
              {arquivoFicha && <p className="mt-2">{arquivoFicha.name}</p>}
              {(arquivoFicha || ficha?.status === 'PENDENTE') && <button type="button" className="botao-sage-verde mt-2" disabled={enviandoFicha} onClick={encaminharFicha}>
                {enviandoFicha ? 'Encaminhando…' : 'Encaminhar ao diretor'}
              </button>}
            </>}
            {statusFicha && <p className="mt-2" role="status">{statusFicha}</p>}
          </section>)}
          </>}
          <div className="perfil-aluno-acoes">
            <Link to={retorno} className="perfil-aluno-voltar">Cancelar</Link>
            <Botao tipo="botao-sage-verde" className="gap-2" type="submit" disabled={anexando || carregandoFoto || salvando}><Save size={17} aria-hidden="true" /> {salvando ? 'Salvando…' : vaga ? 'Salvar e voltar à candidatura' : 'Salvar perfil'}</Botao>
          </div>
        </form>
      </main>
      <Modal show={Boolean(previa)} onHide={() => setPrevia('')} size="xl" centered aria-labelledby="previa-ficha-titulo">
        <Modal.Header closeButton><Modal.Title id="previa-ficha-titulo">Prévia da ficha de matrícula</Modal.Title></Modal.Header>
        <Modal.Body>{previa && <iframe title="Ficha de matrícula em PDF" src={previa} style={{ width: '100%', height: '70vh', border: 0 }} />}</Modal.Body>
        <Modal.Footer>{previa && <a className="botao-sage-verde" href={previa} download="ficha-matricula-estagio.pdf">Baixar PDF</a>}</Modal.Footer>
      </Modal>
      <Footer />
    </div>
  );
}

export default function PerfilAlunoPagina() {
  const { user } = useAuth();
  const perfil = usePerfilAluno({ sincronizar: false });
  if (!perfil.carregando && !perfil.erro) return <PerfilAluno key={user.id} user={user} perfilInicial={perfil} />;
  return <div className="perfil-aluno-pagina d-flex flex-column min-vh-100">
    <Header />
    <main className="perfil-aluno-edicao flex-grow-1">
      <h1>Meu perfil</h1>
      {perfil.carregando ? <p role="status">Carregando perfil…</p> : <p role="alert">
        {mensagemApi(perfil.erro)}{' '}<button type="button" className="btn btn-link" onClick={perfil.recarregar}>Tentar novamente</button>
      </p>}
    </main>
    <Footer />
  </div>;
}
