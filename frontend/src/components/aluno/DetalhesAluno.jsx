import { useState } from 'react';
import { Modal, ProgressBar } from 'react-bootstrap';
import { FileText, GraduationCap, UserRound } from 'lucide-react';
import StatusBadge from '../StatusBadge.jsx';
import Button from '../Button/Button.jsx';
import FormAcaoDiretor from './FormAcaoDiretor.jsx';
import useConsultaApi from '../../hooks/useConsultaApi.js';
import useDocumentosDiretor from '../../hooks/useDocumentosDiretor.js';
import DocumentoAluno from './DocumentoAluno.jsx';
import { analisarAproveitamentoProjeto, baixarAnexoProjeto, baixarCertidao, finalizarEstagio, homologarConclusao, situacoesEstagio } from '../../utils/gestaoAluno.js';
import './DetalhesAluno.css';

function Campo({ titulo, children, destaque = false }) {
  return (
    <div className={`perfil-aluno-campo${destaque ? ' perfil-aluno-campo-destaque' : ''}`}>
      <dt>{titulo}</dt>
      <dd>{children || 'Não informado'}</dd>
    </div>
  );
}

const STATUS_ENCERRAVEIS = ['RASCUNHO', 'EM_ANALISE', 'EM_ANDAMENTO'];
const STATUS_REPROVAVEIS = ['EM_ANALISE', 'EM_ANDAMENTO'];
const TIPOS_PROJETO = { pesquisa: 'Pesquisa', extensao: 'Extensão', ensino: 'Ensino' };
const STATUS_PROJETO = { PENDENTE: 'Pendente', HOMOLOGADO: 'Homologado', INDEFERIDO: 'Indeferido' };

function DetalhesAluno({
  aberto, aluno, aoFechar, perfil = 'professor', aoAtualizar, aoVincularProfessor, aoFinalizarEstagio, aoAnalisarProjeto,
  contratos = [], contratoSelecionadoId, aoSelecionarContrato, carregandoContratos = false, cursos = [], turmas = [],
}) {
  const [acao, setAcao] = useState(null);
  const [mensagem, setMensagem] = useState('');
  const [erroCertidao, setErroCertidao] = useState('');
  const [baixandoCertidao, setBaixandoCertidao] = useState(false);
  const [salvando, setSalvando] = useState(false);
  const [estagioFinalizado, setEstagioFinalizado] = useState(null);
  const [projetoSelecionado, setProjetoSelecionado] = useState(null);
  const [progressoProjetos, setProgressoProjetos] = useState(null);
  const [erroAnexo, setErroAnexo] = useState('');
  const consultarDocumentos = perfil === 'diretor' && aberto && Boolean(aluno?.alunoId);
  const consulta = useDocumentosDiretor({ ativo: consultarDocumentos, alunoId: aluno?.alunoId });
  const consultaProjetos = useConsultaApi(consultarDocumentos ? `/alunos/${aluno.alunoId}/aproveitamento-projetos` : null);
  if (!aluno) return null;

  const estagioAtual = aluno.estagio ?? aluno.estagioVinculado;
  const estagio = estagioFinalizado && (!estagioAtual || estagioFinalizado.id === estagioAtual.id)
    ? estagioFinalizado : estagioAtual;
  const situacao = situacoesEstagio[estagio?.status] ?? aluno.situacao;
  const diretor = perfil === 'diretor' && typeof aoAtualizar === 'function';
  const mostrarSelecao = diretor && contratos.length > 1 && typeof aoSelecionarContrato === 'function';
  const faltaEscolher = mostrarSelecao && contratoSelecionadoId == null
    && contratos.filter(({ status }) => STATUS_ENCERRAVEIS.includes(status)).length > 1;
  const bloqueiaFinalizacao = salvando || (diretor && (faltaEscolher || carregandoContratos));
  const podeReprovar = ['diretor', 'professor'].includes(perfil) && Boolean(estagio?.id)
    && STATUS_REPROVAVEIS.includes(estagio.status);
  const podeEncerrar = Boolean(estagio?.id) && STATUS_ENCERRAVEIS.includes(estagio.status);
  const canceladoPorDesvio = estagio?.status === 'CANCELADO_DESVIO_FUNCAO';
  const certidaoDisponivel = estagio?.status === 'CONCLUIDO' && Boolean(estagio.certidaoDisponivel);
  const podeHomologar = Boolean(estagio?.id)
    && ['EM_ANDAMENTO', 'CONCLUIDO'].includes(estagio.status) && !certidaoDisponivel;

  const abrirAcao = (tipo) => {
    setAcao(tipo);
    setMensagem('');
  };

  const salvar = async (alteracao) => {
    if (!diretor) return aoAtualizar(alteracao);
    setSalvando(true);
    try {
      await aoAtualizar(alteracao);
      setAcao(null);
      setMensagem(alteracao.tipo === 'cadastro' ? 'Cadastro atualizado.' : 'Alteração registrada nesta sessão.');
    } finally { setSalvando(false); }
  };

  const salvarAcao = async (alteracao) => {
    if (alteracao.tipo === 'homologar') {
      if (!diretor || bloqueiaFinalizacao || !podeHomologar) return;
      setSalvando(true);
      try {
        const resultado = await homologarConclusao(estagio.id);
        setEstagioFinalizado({ ...estagio, status: resultado.status, certidaoDisponivel: Boolean(resultado.homologado_em) });
        setAcao(null);
        setMensagem('Conclusão homologada. A certidão oficial está disponível.');
        aoFinalizarEstagio?.(resultado);
      } finally {
        setSalvando(false);
      }
      return;
    }

    if (alteracao.tipo === 'horas') {
      setSalvando(true);
      try {
        const { solicitacao, progresso } = await analisarAproveitamentoProjeto(projetoSelecionado.id, alteracao);
        setProgressoProjetos(progresso);
        setAcao(null);
        setMensagem(solicitacao.status === 'HOMOLOGADO' ? 'Horas homologadas.' : 'Solicitação indeferida.');
        consultaProjetos.recarregar();
        aoAnalisarProjeto?.();
      } finally {
        setSalvando(false);
      }
      return;
    }

    if (!['cancelar-desvio-funcao', 'encerrar'].includes(alteracao.tipo)) return salvar(alteracao);
    if (bloqueiaFinalizacao || (alteracao.tipo === 'encerrar' ? !podeEncerrar : !podeReprovar)) return;

    setSalvando(true);
    try {
      const resultado = await finalizarEstagio(estagio.id, alteracao);
      setEstagioFinalizado({
        ...estagio,
        status: resultado.status,
        motivoEncerramento: resultado.motivo_encerramento,
        horasCurriculares: resultado.horas_curriculares,
      });
      setAcao(null);
      setMensagem(resultado.status === 'CANCELADO_DESVIO_FUNCAO'
        ? 'Estágio cancelado por desvio de função.'
        : 'Estágio encerrado.');
      setProgressoProjetos(null);
      consultaProjetos.recarregar();
      aoFinalizarEstagio?.(resultado);
    } finally {
      setSalvando(false);
    }
  };

  const baixarPdf = async () => {
    setBaixandoCertidao(true);
    setErroCertidao('');
    try {
      await baixarCertidao(estagio.id);
    } catch (error) {
      setErroCertidao(error.message);
    } finally {
      setBaixandoCertidao(false);
    }
  };

  const baixarProjeto = async (id, anexo) => {
    setErroAnexo('');
    try {
      await baixarAnexoProjeto(id, anexo);
    } catch (error) {
      setErroAnexo(error.message);
    }
  };

  const { progresso = {} } = aluno;
  const documentos = consultarDocumentos ? consulta.documentos : aluno.documentos || [];
  const gruposDocumentos = [...documentos.reduce((grupos, documento) => {
    const id = documento.estagioId ?? documento.estagio_id ?? null;
    const chave = id == null ? 'aluno' : `estagio-${id}`;
    if (!grupos.has(chave)) {
      const contrato = contratos.find((item) => String(item.id) === String(id));
      const empresa = contrato?.empresa || documento.empresa || (String(estagio?.id) === String(id) ? estagio?.empresa : null);
      grupos.set(chave, { chave, titulo: id == null ? 'Documentos do aluno' : `Estágio #${id}${empresa ? ` · ${empresa}` : ''}`, documentos: [] });
    }
    grupos.get(chave).documentos.push(documento);
    return grupos;
  }, new Map()).values()];
  const progressoAtual = consultaProjetos.dados?.progresso ?? progressoProjetos;
  const metaHoras = progressoAtual?.horas_exigidas ?? progresso.metaHoras ?? 0;
  const { horasEstagio = 0 } = progresso;
  const horasProjeto = progressoAtual?.horas_projetos_homologadas ?? progresso.horasProjeto ?? 0;
  const horasConcluidas = progressoAtual?.horas_curriculares
    ?? (estagioFinalizado && estagioFinalizado.id === estagio?.id && estagioAtual?.status !== estagioFinalizado.status
      ? (estagioFinalizado.horasCurriculares ?? progresso.horasConcluidas ?? 0) : (progresso.horasConcluidas ?? 0));
  const percentual = metaHoras > 0 ? Math.min(100, Math.max(0, Math.floor(horasConcluidas / metaHoras * 100))) : 0;
  const saldoRestante = Math.max(0, metaHoras - horasConcluidas);

  return (
    <Modal show={aberto} onHide={salvando ? undefined : aoFechar} size="xl" centered scrollable fullscreen="sm-down"
      className="detalhes-aluno" aria-labelledby="detalhes-aluno-titulo">
      <Modal.Header closeButton={!salvando} closeLabel="Fechar detalhes do aluno">
        <Modal.Title as="h1" id="detalhes-aluno-titulo">
          <GraduationCap size={22} aria-hidden="true" /> Detalhes do Aluno
        </Modal.Title>
      </Modal.Header>
      <Modal.Body>
        <div className="perfil-aluno-cabecalho">
          <div className="perfil-aluno-cabecalho-titulo">
            <h2>Perfil do Aluno</h2>
            <StatusBadge status={situacao} />
          </div>
          {(diretor || podeReprovar) && <div className="perfil-aluno-acoes perfil-aluno-acoes-globais">
            {diretor && <button type="button" className="perfil-aluno-botao" disabled={salvando}
              onClick={() => abrirAcao('cadastro')}>Editar Cadastro</button>}
            {diretor && aoVincularProfessor && (
              <button type="button" className="perfil-aluno-botao" onClick={aoVincularProfessor} disabled={salvando}>
                {estagio?.professorOrientador && estagio.professorOrientador !== 'Sem orientador'
                  ? 'Gerenciar orientador'
                  : 'Vincular orientador'}
              </button>
            )}
            {podeReprovar && <button type="button" className="perfil-aluno-botao perfil-aluno-botao-perigo" disabled={bloqueiaFinalizacao}
              onClick={() => abrirAcao('cancelar-desvio-funcao')}>Reprovar por desvio de função</button>}
            {diretor && <button type="button" className="perfil-aluno-botao perfil-aluno-botao-perigo" disabled={bloqueiaFinalizacao || !podeEncerrar}
              onClick={() => abrirAcao('encerrar')}>Encerrar Estágio</button>}
          </div>}
        </div>
        {mostrarSelecao && <div className="mb-3">
          <label className="form-label" htmlFor="contrato-detalhes-aluno">Estágio</label>
          <select id="contrato-detalhes-aluno" className="form-select" value={contratoSelecionadoId ?? ''} disabled={salvando}
            aria-describedby={faltaEscolher ? 'contrato-detalhes-ajuda' : undefined}
            onChange={(e) => {
              setAcao(null);
              setMensagem('');
              setErroCertidao('');
              setEstagioFinalizado(null);
              aoSelecionarContrato(e.target.value ? Number(e.target.value) : null);
            }}>
            <option value="">Selecione o estágio</option>
            {contratos.map((contrato) => <option key={contrato.id} value={contrato.id}>
              #{contrato.id} · {contrato.empresa} · {situacoesEstagio[contrato.status] ?? contrato.status}
            </option>)}
          </select>
          {faltaEscolher && <p id="contrato-detalhes-ajuda" className="form-text">Selecione o contrato antes de reprovar ou encerrar.</p>}
        </div>}
        {mensagem && <p className="perfil-aluno-sucesso" role="status">{mensagem}</p>}
        {acao && <FormAcaoDiretor key={acao === 'horas' ? `horas-${projetoSelecionado.id}` : acao}
          acao={acao} aluno={aluno} estagio={estagio} projeto={projetoSelecionado} salvando={salvando} cursos={cursos} turmas={turmas}
          aoSalvar={salvarAcao} aoCancelar={() => setAcao(null)} />}

        <div className="perfil-aluno-layout">
          <div className="perfil-aluno-resumo">
            <section className="perfil-aluno-cartao" aria-labelledby="perfil-aluno-nome">
              <div className="perfil-aluno-identidade">
                <div className="perfil-aluno-avatar" aria-hidden="true"><UserRound size={27} /></div>
                <div>
                  <h3 id="perfil-aluno-nome">{aluno.nome}</h3>
                  <p>Matrícula: {aluno.matricula}</p>
                </div>
              </div>
              <dl className="perfil-aluno-campos">
                <Campo titulo="Curso:">{aluno.curso}</Campo>
                <Campo titulo="E-mail:">{aluno.email}</Campo>
                <Campo titulo="Telefone:">{aluno.telefone}</Campo>
                <Campo titulo="CPF:">{aluno.cpf}</Campo>
                <Campo titulo="Semestre:">{aluno.semestre ? `${aluno.semestre}º semestre` : null}</Campo>
              </dl>
            </section>

            <section className="perfil-aluno-cartao" aria-labelledby="perfil-aluno-estagio">
              <h3 id="perfil-aluno-estagio" className="perfil-aluno-titulo">Estágio</h3>
              {estagio ? (
                <dl className="perfil-aluno-campos">
                  <Campo titulo="Empresa concedente:">{estagio.empresa}</Campo>
                  <Campo titulo="CNPJ:">{estagio.cnpj}</Campo>
                  <Campo titulo="Supervisor (empresa):">{estagio.supervisorEstagio}</Campo>
                  <Campo titulo="Orientador designado:">{estagio.professorOrientador}</Campo>
                  <Campo titulo="Vigência do TCE:">
                    {estagio.dataInicio || estagio.dataFim
                      ? `${estagio.dataInicio || 'Não informada'} a ${estagio.dataFim || 'Não informada'}` : null}
                  </Campo>
                  <Campo titulo="Carga horária semanal:">{estagio.cargaHorariaSemanal}</Campo>
                  <Campo titulo="Seguro contra acidentes:">{estagio.seguro}</Campo>
                  {estagio.motivoEncerramento && (
                    <Campo titulo={estagio.status === 'CANCELADO_DESVIO_FUNCAO' ? 'Parecer pedagógico:' : 'Motivo do encerramento:'}>
                      {estagio.motivoEncerramento}
                    </Campo>
                  )}
                </dl>
              ) : (
                <p className="perfil-aluno-vazio">O estudante ainda não possui vínculo de estágio, empresa concedente ou professor orientador.</p>
              )}
            </section>

            <section className="perfil-aluno-cartao" aria-labelledby="perfil-aluno-carga-horaria">
              <h3 id="perfil-aluno-carga-horaria" className="perfil-aluno-titulo">Painel de Carga Horária</h3>
              <ProgressBar now={percentual} aria-label="Carga horária concluída" />
              <div className="perfil-aluno-progresso-legenda">
                <span>{horasConcluidas}h válidas para o curso de {metaHoras}h obrigatórias</span>
                <strong>{percentual}% concluído</strong>
              </div>
              <dl className="perfil-aluno-campos">
                <Campo titulo="Horas registradas neste estágio:">{horasEstagio}h</Campo>
                <Campo titulo="Aproveitamento de projetos:">
                  {horasProjeto}h{progressoAtual && ` / ${progressoAtual.limite_horas_projetos}h`}
                </Campo>
                <Campo titulo="Saldo restante:" destaque={saldoRestante > 0}>{saldoRestante}h</Campo>
              </dl>
              {consultarDocumentos && <>
                {consultaProjetos.erro && <p role="alert">{consultaProjetos.erro.message}</p>}
                {consultaProjetos.carregando && <p role="status">Carregando solicitações de projetos…</p>}
                {erroAnexo && <p role="alert">{erroAnexo}</p>}
                {consultaProjetos.dados?.solicitacoes.length === 0 && <p className="perfil-aluno-ajuda">Nenhuma solicitação de aproveitamento.</p>}
                <ul className="list-unstyled mb-0">
                  {consultaProjetos.dados?.solicitacoes.map((projeto) => <li key={projeto.id} className="border-top py-2">
                    <strong>{projeto.titulo}</strong>
                    <div className="small">
                      {TIPOS_PROJETO[projeto.tipo]} · Estágio #{projeto.estagio_id} · {projeto.horas_solicitadas}h solicitadas · {STATUS_PROJETO[projeto.status]}
                      {projeto.status === 'HOMOLOGADO' && ` · ${projeto.horas_homologadas}h homologadas`}
                    </div>
                    {projeto.parecer && <p className="small mb-1">{projeto.parecer}</p>}
                    <div className="perfil-aluno-acoes">
                      <button type="button" className="perfil-aluno-acao-inline" onClick={() => baixarProjeto(projeto.id, 'certificado')}>Certificado</button>
                      <button type="button" className="perfil-aluno-acao-inline" onClick={() => baixarProjeto(projeto.id, 'declaracao-horas')}>Declaração de horas</button>
                      {projeto.status === 'PENDENTE' && <button type="button" className="perfil-aluno-acao-inline" disabled={salvando}
                        onClick={() => {
                          setProjetoSelecionado(projeto);
                          abrirAcao('horas');
                        }}>Validar Horas</button>}
                    </div>
                  </li>)}
                </ul>
              </>}
              {canceladoPorDesvio && <p className="perfil-aluno-ajuda">As horas deste estágio cancelado continuam no histórico, mas não contam para a carga horária do curso.</p>}
              {diretor && <div className="perfil-aluno-homologacao">
                {erroCertidao && <p className="perfil-aluno-erro" role="alert">{erroCertidao}</p>}
                {certidaoDisponivel ? <>
                  <p className="perfil-aluno-sucesso">Conclusão homologada pela Direção.</p>
                  <button type="button" className="perfil-aluno-botao" disabled={baixandoCertidao} onClick={baixarPdf}>
                    {baixandoCertidao ? 'Baixando…' : 'Baixar certidão oficial (PDF)'}
                  </button>
                </> : <>
                  <button type="button" className="perfil-aluno-botao perfil-aluno-botao-primario perfil-aluno-botao-homologar"
                    disabled={bloqueiaFinalizacao || !podeHomologar} onClick={() => setAcao('homologar')}>
                    Homologar conclusão
                  </button>
                  <p className="perfil-aluno-ajuda">A Direção pode homologar após a conclusão ou concluir e homologar se as horas e os documentos do estágio estiverem em dia. A certidão também exige a carga curricular do curso.</p>
                </>}
              </div>}
            </section>
          </div>

          <section className="perfil-aluno-cartao perfil-aluno-documentos" aria-labelledby="perfil-aluno-documentos">
            <h3 id="perfil-aluno-documentos" className="perfil-aluno-titulo">Documentos</h3>
            <p className="perfil-aluno-subtitulo">Documentos organizados por estágio</p>
            {consulta.erro && <p role="alert">{consulta.erro}</p>}
            {consulta.carregando && <p role="status">Carregando documentos…</p>}
            {gruposDocumentos.length > 0 ? (
              <div className="perfil-aluno-documentos-grupos">
                {gruposDocumentos.map((grupo) => <section key={grupo.chave} className="perfil-aluno-documentos-grupo" aria-label={grupo.titulo}>
                  <h4 className="perfil-aluno-documentos-grupo-titulo">{grupo.titulo}</h4>
                  <ul className="perfil-aluno-documentos-lista">
                    {grupo.documentos.map((documento) => (
                      <DocumentoAluno key={documento.id} documento={documento} perfil={perfil}
                        aoAtualizar={consultarDocumentos ? (alteracao) => consulta.avaliar(documento, alteracao) : typeof aoAtualizar === 'function' ? salvar : undefined} />
                    ))}
                  </ul>
                </section>)}
              </div>
            ) : !consulta.carregando && !consulta.erro && (
              <div className="perfil-aluno-documentos-vazio">
                <FileText size={30} strokeWidth={1.5} aria-hidden="true" />
                <p>Nenhum documento ou relatório registrado.</p>
              </div>
            )}
          </section>
        </div>
      </Modal.Body>
      <Modal.Footer><Button tipo="botao-sage-verde" onClick={aoFechar} disabled={salvando}>Fechar</Button></Modal.Footer>
    </Modal>
  );
}

export default DetalhesAluno;
