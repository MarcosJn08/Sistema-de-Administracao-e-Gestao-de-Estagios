import { useState } from 'react';
import { Modal } from 'react-bootstrap';
import { GraduationCap } from 'lucide-react';
import { mascararCampoAluno, validarCamposAluno } from '../../utils/camposAluno.js';
import Button from '../Button/Button.jsx';
import './ModalCadastroAluno.css';

function ModalCadastroAluno({ aberto, cursos, turmas, erroAcademico, aoCadastrar, aoFechar }) {
  const [camposInvalidos, setCamposInvalidos] = useState({});
  const [cursoSelecionado, setCursoSelecionado] = useState('');
  const [erro, setErro] = useState('');
  const [carregando, setCarregando] = useState(false);

  const cadastrar = async (evento) => {
    evento.preventDefault();
    const form = evento.currentTarget;
    const dados = Object.fromEntries(new FormData(form));
    const erros = validarCamposAluno(dados);
    for (const campo of form.elements) {
      if (campo.name && !campo.validity.valid) erros[campo.name] ||= campo.validationMessage;
      if (campo.required && !String(campo.value).trim()) erros[campo.name] = 'Preencha este campo.';
    }
    dados.email = dados.email.trim().toLowerCase();
    if (dados.email && !dados.email.endsWith('@aluno.ifnmg.edu.br')) erros.email = 'Use um e-mail @aluno.ifnmg.edu.br.';
    setCamposInvalidos(erros);
    setErro('');
    if (Object.keys(erros).length) {
      form.elements.namedItem(Object.keys(erros)[0])?.focus();
      return;
    }
    setCarregando(true);

    try {
      await aoCadastrar({ ...dados, semestre: Number(dados.semestre) });
      aoFechar();
    } catch (error) {
      const detalhes = Object.fromEntries(Object.entries(error.errors || {}).map(([campo, mensagens]) => [campo, [].concat(mensagens).join(' ')]));
      setCamposInvalidos(detalhes);
      setErro(Object.keys(detalhes).length ? 'Confira os campos destacados.' : error.message || 'Erro ao cadastrar aluno.');

    } finally {
      setCarregando(false);
    }
  };

  const campoProps = (nome) => ({
    name: nome,
    className: camposInvalidos[nome] ? 'campo-aluno-invalido' : '',
    'aria-invalid': Boolean(camposInvalidos[nome]),
    'aria-describedby': camposInvalidos[nome] ? `erro-cadastro-${nome}` : undefined,
  });
  const feedback = (nome) => camposInvalidos[nome] && <small className="text-danger" id={`erro-cadastro-${nome}`} role="alert">{camposInvalidos[nome]}</small>;

  const fechar = () => {
    if (carregando) return;
    setErro('');
    aoFechar();
  };

  return (
    <Modal show={aberto} onHide={fechar} centered scrollable size="lg" className="modal-cadastro-aluno"
      aria-labelledby="modal-cadastro-aluno-titulo">
      <Modal.Header closeButton closeLabel="Fechar">
        <Modal.Title as="h2" id="modal-cadastro-aluno-titulo">
          <GraduationCap size={21} aria-hidden="true" /> Cadastrar aluno
        </Modal.Title>
      </Modal.Header>

      <Modal.Body>
        <form id="cadastro-aluno-form" noValidate onSubmit={cadastrar} onChange={(evento) => {
          const campo = evento.target;
          campo.value = mascararCampoAluno(campo.name, campo.value);
          setCamposInvalidos((atuais) => ({ ...atuais, [campo.name]: undefined }));
        }}>
          <p className="modal-cadastro-aluno-ajuda">O aluno será cadastrado inicialmente com a situação “Sem estágio”.</p>
          {erro && <p className="modal-cadastro-aluno-erro" role="alert">{erro}</p>}
          {erroAcademico && <p className="modal-cadastro-aluno-erro" role="alert">{erroAcademico}</p>}
          <div className="modal-cadastro-aluno-formulario">
            <label>Nome completo
              <input {...campoProps('nome')} required maxLength={120} autoFocus />
              {feedback('nome')}
            </label>
            <label>Matrícula
              <input {...campoProps('matricula')} required maxLength={32} />
              {feedback('matricula')}
            </label>
            <label>CPF
              <input {...campoProps('cpf')} required inputMode="numeric" pattern="[0-9]{11}|[0-9]{3}\.[0-9]{3}\.[0-9]{3}-[0-9]{2}" maxLength={14} placeholder="000.000.000-00" />
              {feedback('cpf')}
            </label>
            <label>Data de nascimento
              <input {...campoProps('dataNascimento')} type="date" required />
              {feedback('dataNascimento')}
            </label>
            <label>E-mail institucional
              <input {...campoProps('email')} type="email" required maxLength={160} placeholder="nome@aluno.ifnmg.edu.br" />
              {feedback('email')}
            </label>
            <label>Telefone
              <input {...campoProps('telefone')} type="tel" required maxLength={15} placeholder="(00) 00000-0000" />
              {feedback('telefone')}
            </label>
            <label>Curso
              <select {...campoProps('curso_id')} value={cursoSelecionado} required onChange={(evento) => setCursoSelecionado(evento.target.value)}>
                <option value="" disabled>Selecione</option>
                {cursos.map((curso) => <option key={curso.id} value={curso.id}>{curso.nome}</option>)}
              </select>
              {feedback('curso_id')}
            </label>
            <label>Turma
              <select {...campoProps('turma_id')} key={cursoSelecionado} defaultValue="" required disabled={!cursoSelecionado}>
                <option value="" disabled>Selecione a turma</option>
                {turmas.filter((turma) => String(turma.curso_id) === cursoSelecionado).map((turma) => <option key={turma.id} value={turma.id}>{turma.nome} · {turma.ano}/{turma.semestre}</option>)}
              </select>
              {feedback('turma_id')}
            </label>
            <label>Semestre
              <input {...campoProps('semestre')} type="number" min="1" max="20" defaultValue="1" required />
              {feedback('semestre')}
            </label>
            <label>Período/ano
              <input {...campoProps('periodoAno')} required inputMode="numeric" maxLength={6} pattern="[0-9]{4}/[12]" placeholder="Ex.: 2026/2" />
              {feedback('periodoAno')}
            </label>
            <label>Turno
              <select {...campoProps('turno')} defaultValue="" required>
                <option value="" disabled>Selecione</option>
                <option value="Matutino">Matutino</option>
                <option value="Vespertino">Vespertino</option>
                <option value="Noturno">Noturno</option>
                <option value="Integral">Integral</option>
              </select>
              {feedback('turno')}
            </label>
          </div>
        </form>
      </Modal.Body>
      <Modal.Footer>
        <Button tipo="botao-acao-contorno" onClick={fechar}>Cancelar</Button>
        <button type="submit" form="cadastro-aluno-form" className="botao-sage-verde" disabled={carregando || Boolean(erroAcademico)}>
          {carregando ? 'Cadastrando...' : 'Cadastrar aluno'}
        </button>
      </Modal.Footer>
    </Modal>
  );
}

export default ModalCadastroAluno;
