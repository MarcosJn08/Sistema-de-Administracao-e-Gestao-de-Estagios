import { useEffect, useState } from 'react';
import { Alert, Col, Container, Row, Spinner } from 'react-bootstrap';
import { useNavigate } from 'react-router-dom';
import Header from '../components/Header.jsx';
import Footer from '../components/Footer.jsx';
import CardPequeno from '../components/CardPequeno.jsx';
import CardDocumentos from '../components/diretor/CardDocumentos.jsx';
import CardEstagiosPorStatus from '../components/diretor/CardEstagiosPorStatus.jsx';
import CardAtividadeRecente from '../components/diretor/CardAtividadeRecente.jsx';
import CardAcoesRapidas from '../components/diretor/CardAcoesRapidas.jsx';
import CardProximosVencimentos from '../components/diretor/CardProximosVencimentos.jsx';
import ModalAnaliseDocumento from '../components/documento/ModalAnaliseDocumento.jsx';
import ModalCadastroAluno from '../components/aluno/ModalCadastroAluno.jsx';
import ModalProfessor from '../components/orientador/ModalProfessor.jsx';
import ModalGerenciarCursos from '../components/curso/ModalGerenciarCursos.jsx';
import ModalGerenciarTurmas from '../components/curso/ModalGerenciarTurmas.jsx';
import ToastAlerta from '../components/ToastAlerta.jsx';
import Button from '../components/Button/Button.jsx';
import { departamentosPadrao, statusOrientadorPadrao } from '../constants/gestaoAcademica.js';
import useConsultaApi from '../hooks/useConsultaApi.js';
import useDocumentosDiretor from '../hooks/useDocumentosDiretor.js';
import api from '../services/api.js';
import '../App.css';

const statusPendentes = ['Pendente', 'Em análise', 'Correção solicitada'];
const ehFichaAvulsa = (documento) => documento.tipo === 'FICHA_MATRICULA'
  && documento.estagioId == null && documento.aluno_id != null;

function DashboardDiretor() {
  const navigate = useNavigate();
  const { dados: dashboardData, carregando, erro, recarregar } = useConsultaApi('/dashboard/diretor');
  const { documentos, avaliar, recarregar: recarregarDocumentos, erro: erroDocumentos, carregando: carregandoDocumentos } = useDocumentosDiretor();
  const [documentoSelecionado, setDocumentoSelecionado] = useState(null);
  const [cursos, setCursos] = useState([]);
  const [turmas, setTurmas] = useState([]);
  const [erroAcademico, setErroAcademico] = useState('');
  const [versaoAcademica, setVersaoAcademica] = useState(0);
  const [cadastroAlunoAberto, setCadastroAlunoAberto] = useState(false);
  const [cadastroProfessorAberto, setCadastroProfessorAberto] = useState(false);
  const [gerenciarCursosAberto, setGerenciarCursosAberto] = useState(false);
  const [gerenciarTurmasAberto, setGerenciarTurmasAberto] = useState(false);
  const [mensagem, setMensagem] = useState('');

  useEffect(() => {
    let ativo = true;
    Promise.all([
      api.get('/cursos', { params: { status: 'ativo', per_page: 100 } }),
      api.get('/turmas', { params: { per_page: 100 } }),
    ]).then(([resCursos, resTurmas]) => {
      if (!ativo) return;
      setCursos(resCursos.data.data ?? []);
      setTurmas((resTurmas.data.data?.data ?? []).filter((turma) => turma.status === 'ativa'));
      setErroAcademico('');
    }).catch(() => { if (ativo) setErroAcademico('Não foi possível carregar os cursos e turmas. Recarregue a página.'); });
    return () => { ativo = false; };
  }, [versaoAcademica]);

  const fichaMaisRecentePorAluno = new Map();
  for (const documento of documentos.filter(ehFichaAvulsa)) {
    const id = Number(documento.id);
    const ultimaFichaId = fichaMaisRecentePorAluno.get(documento.aluno_id);
    if (ultimaFichaId == null || id > ultimaFichaId) {
      fichaMaisRecentePorAluno.set(documento.aluno_id, id);
    }
  }

  const pendencias = documentos
    .filter((documento) => !ehFichaAvulsa(documento) || Number(documento.id) === fichaMaisRecentePorAluno.get(documento.aluno_id))
    .filter((documento) => statusPendentes.includes(documento.status))
    .slice(0, 5)
    .map((documento) => ({
      id: documento.id,
      nome: documento.aluno,
      descricao: documento.nome,
      empresa: documento.empresa,
      data: documento.data,
      status: documento.status,
      acoes: [documento.podeAvaliar ? 'Analisar' : 'Ver'],
    }));

  const documentoAberto = documentos.find((documento) => documento.id === documentoSelecionado);

  const salvarAvaliacao = async (documento, decisao) => {
    const status = await avaliar(documento, decisao);
    setMensagem(`${documento.nome} de ${documento.aluno}: ${status.toLowerCase()}.`);
    recarregar();
  };

  const cadastrarAluno = async (novoAluno) => {
    if (!novoAluno.nome || !novoAluno.matricula || !novoAluno.email) {
      throw new Error('Preencha os campos obrigatórios.');
    }
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(novoAluno.email)) throw new Error('Informe um e-mail válido.');

    await api.post('/usuarios', {
      nome: novoAluno.nome,
      email: novoAluno.email,
      password: novoAluno.matricula + '@Sage',
      perfil: 'ALUNO',
      matricula: novoAluno.matricula,
      cpf: novoAluno.cpf,
      curso_id: Number(novoAluno.curso_id),
      turma_id: Number(novoAluno.turma_id),
      telefone: novoAluno.telefone,
      dataNascimento: novoAluno.dataNascimento,
      semestre: novoAluno.semestre,
      periodoAno: novoAluno.periodoAno,
      turno: novoAluno.turno,
    });

    setMensagem('Aluno cadastrado com sucesso.');
    recarregar();
  };

  const salvarProfessor = async (professor) => {
    if (!professor.nome || !professor.siape || !professor.email) {
      throw new Error('Preencha os campos obrigatórios.');
    }
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(professor.email)) throw new Error('Informe um e-mail institucional válido.');

    if (professor.id && !String(professor.id).startsWith('professor-')) {
      await api.put(`/usuarios/${professor.id}`, {
        nome: professor.nome,
        email: professor.email,
        siape: professor.siape,
        cpf: professor.cpf,
        titulacao: professor.titulacao,
        departamento: professor.departamento,
        areaAtuacao: professor.areaAtuacao,
        regimeTrabalho: professor.regimeTrabalho,
        telefone: professor.telefone,
        maximoOrientandos: professor.maximoOrientandos,
      });
    } else {
      await api.post('/usuarios', {
        nome: professor.nome,
        email: professor.email,
        password: professor.siape + '@Sage',
        perfil: 'PROFESSOR',
        siape: professor.siape,
        cpf: professor.cpf,
        titulacao: professor.titulacao,
        departamento: professor.departamento,
        areaAtuacao: professor.areaAtuacao,
        regimeTrabalho: professor.regimeTrabalho,
        telefone: professor.telefone,
        maximoOrientandos: professor.maximoOrientandos,
      });
    }

    setMensagem(professor.id ? 'Orientador atualizado com sucesso.' : 'Orientador cadastrado com sucesso.');
    recarregar();
  };

  const acoesRapidas = [
    {
      id: 'aluno',
      rotulo: 'Cadastrar aluno',
      icone: 'bi bi-person-plus',
      aoClicar: () => setCadastroAlunoAberto(true),
    },
    {
      id: 'professor',
      rotulo: 'Cadastrar professor',
      icone: 'bi bi-person-workspace',
      aoClicar: () => setCadastroProfessorAberto(true),
    },
    {
      id: 'empresas',
      rotulo: 'Gerenciar empresas',
      icone: 'bi bi-building',
      aoClicar: () => navigate('/sage/diretor/convenios'),
    },
    {
      id: 'cursos',
      rotulo: 'Gerenciar cursos',
      icone: 'bi bi-book',
      aoClicar: () => setGerenciarCursosAberto(true),
    },
    {
      id: 'turmas',
      rotulo: 'Gerenciar turmas',
      icone: 'bi bi-people',
      aoClicar: () => setGerenciarTurmasAberto(true),
    },
  ];

  const indicadores = dashboardData?.indicadores || [];
  const estagiosPorStatus = dashboardData?.estagios_por_status || { total: 0, itens: [] };
  const atividadesRecentes = dashboardData?.atividades_recentes || [];
  const proximosVencimentos = dashboardData?.proximos_vencimentos || [];

  return (
    <div className="d-flex flex-column min-vh-100" style={{ backgroundColor: '#f4f6f8' }}>
      <Header
        pagina01="Dashboard"
        pagina02="Alunos"
        pagina03="Orientadores"
        pagina04="Empresas"
        pagina05="Documentos"
        pagina06="Relatórios"
        paginaAtiva="Dashboard"
      />

      <main className="flex-grow-1 py-4">
        <Container style={{ maxWidth: '1200px' }} className="px-3">
          {carregando && (
            <div className="d-flex justify-content-center align-items-center py-5">
              <Spinner animation="border" variant="success" role="status" className="me-2" />
              <span>Carregando métricas do painel...</span>
            </div>
          )}

          {erro && (
            <Alert variant="danger" className="d-flex justify-content-between align-items-center mb-4">
              <span>{erro.message}</span>
              <Button onClick={recarregar}>Tentar novamente</Button>
            </Alert>
          )}

          {mensagem && <Alert variant="success" dismissible onClose={() => setMensagem('')} role="status">{mensagem}</Alert>}

          {dashboardData && (
            <Row className="g-4 mb-4">
              {indicadores.map((indicador) => (
                <Col key={indicador.id} xs={12} sm={6} lg={3}>
                  <CardPequeno
                    titulo={indicador.titulo}
                    valor={indicador.valor}
                    texto={indicador.texto}
                    icone={indicador.icone}
                    cor={indicador.cor}
                    corFundo={indicador.corFundo}
                  />
                </Col>
              ))}
            </Row>
          )}

          <Row className="g-4 mb-4">
            <Col xs={12}>
              {erroDocumentos && <Alert variant="danger">{erroDocumentos}</Alert>}
              {carregandoDocumentos && <p role="status">Carregando documentos…</p>}
              <CardDocumentos
                titulo="Pendências para análise"
                documentos={pendencias}
                carregando={carregandoDocumentos}
                erro={Boolean(erroDocumentos)}
                textoVerTodos="Ver todas as pendências"
                aoVerTodos={() => navigate('/sage/diretor/documentos')}
                aoClicarAcao={(documento) => setDocumentoSelecionado(documento.id)}
              />
            </Col>
          </Row>

          {dashboardData && (
            <Row className="g-4">
              <Col xs={12} md={6}>
                <CardEstagiosPorStatus itens={estagiosPorStatus.itens} total={estagiosPorStatus.total} />
              </Col>
              <Col xs={12} md={6}>
                <CardAtividadeRecente atividades={atividadesRecentes} />
              </Col>
              <Col xs={12} md={6}>
                <CardAcoesRapidas acoes={acoesRapidas} />
              </Col>
              <Col xs={12} md={6}>
                <CardProximosVencimentos itens={proximosVencimentos} />
              </Col>
            </Row>
          )}
        </Container>
      </main>

      {documentoAberto && <ModalAnaliseDocumento key={documentoAberto.id} documento={documentoAberto}
        aoAvaliar={salvarAvaliacao} aoRecarregar={recarregarDocumentos} aoFechar={() => setDocumentoSelecionado(null)} />}
      <ModalCadastroAluno
        key={cadastroAlunoAberto ? 'cadastro-aluno-aberto' : 'cadastro-aluno-fechado'}
        aberto={cadastroAlunoAberto}
        cursos={cursos}
        turmas={turmas}
        erroAcademico={erroAcademico}
        aoCadastrar={cadastrarAluno}
        aoFechar={() => setCadastroAlunoAberto(false)}
      />
      <ModalProfessor
        key={cadastroProfessorAberto ? 'cadastro-professor-aberto' : 'cadastro-professor-fechado'}
        aberto={cadastroProfessorAberto}
        departamentos={departamentosPadrao}
        statusDisponiveis={statusOrientadorPadrao}
        aoSalvar={salvarProfessor}
        aoFechar={() => setCadastroProfessorAberto(false)}
      />
      <ModalGerenciarCursos
        key={gerenciarCursosAberto ? 'cursos-aberto' : 'cursos-fechado'}
        aberto={gerenciarCursosAberto}
        aoFechar={() => setGerenciarCursosAberto(false)}
        aoAtualizar={() => {
          setMensagem('Cursos atualizados com sucesso.');
          setVersaoAcademica((atual) => atual + 1);
          recarregar();
        }}
      />
      <ModalGerenciarTurmas aberto={gerenciarTurmasAberto} aoFechar={() => setGerenciarTurmasAberto(false)}
        aoAtualizar={() => { setMensagem('Turmas atualizadas com sucesso.'); setVersaoAcademica((atual) => atual + 1); recarregar(); }} />
      <ToastAlerta mensagem={mensagem} aoFechar={() => setMensagem('')} />
      <Footer />
    </div>
  );
}

export default DashboardDiretor;
