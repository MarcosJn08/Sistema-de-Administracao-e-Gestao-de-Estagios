import { useEffect, useRef, useState } from 'react';

const MINIMO_PARECER = 20;
const titulos = {
  cadastro: 'Editar cadastro', horas: 'Validar horas de projetos',
  encerrar: 'Encerrar estágio', homologar: 'Homologar carga horária e emitir certidão',
  'cancelar-desvio-funcao': 'Reprovar por desvio de função',
};
const confirmacoes = {
  horas: 'Confirmar análise',
  'cancelar-desvio-funcao': 'Confirmar reprovação',
  encerrar: 'Confirmar encerramento',
  homologar: 'Confirmar homologação',
};

export default function FormAcaoDiretor({ acao, aluno, estagio, projeto, salvando, aoSalvar, aoCancelar, cursos = [], turmas = [] }) {
  const [erro, setErro] = useState('');
  const [cursoId, setCursoId] = useState(() => String(aluno.cursoId ?? cursos.find((curso) => curso.nome === aluno.curso)?.id ?? ''));
  const [decisaoProjeto, setDecisaoProjeto] = useState('HOMOLOGADO');
  const tituloRef = useRef(null);
  const cancelando = acao === 'cancelar-desvio-funcao';
  const encerrando = acao === 'encerrar';
  useEffect(() => { tituloRef.current?.focus(); }, []);
  const salvar = async (evento) => {
    evento.preventDefault();
    if (salvando) return;

    setErro('');
    const valores = Object.fromEntries(new FormData(evento.currentTarget));
    try { await aoSalvar({ tipo: acao, ...valores }); } catch (error) { setErro(error.message); }
  };

  return (
    <form className="perfil-aluno-formulario" onSubmit={salvar} aria-labelledby="acao-diretor-titulo" aria-busy={salvando}>
      <h3 id="acao-diretor-titulo" ref={tituloRef} tabIndex={-1}>{titulos[acao]}</h3>
      {erro && <p className="perfil-aluno-erro" role="alert">{erro}</p>}
      {acao === 'cadastro' && <div className="perfil-aluno-form-grid">
        {[
          ['nome', 'Nome completo', 'text', true, 255], ['matricula', 'Matrícula', 'text', true, 32],
          ['email', 'E-mail', 'email', true, 254], ['cpf', 'CPF', 'text', false, 14], ['telefone', 'Telefone', 'tel', false, 30],
        ].map(([campo, rotulo, tipo, obrigatorio, limite]) => (
          <label key={campo}>{rotulo}<input name={campo} type={tipo} defaultValue={aluno[campo] || ''} required={obrigatorio} maxLength={limite}
            pattern={campo === 'cpf' ? '[0-9]{11}|[0-9]{3}\\.[0-9]{3}\\.[0-9]{3}-[0-9]{2}' : undefined} /></label>
        ))}
        <label>Curso
          <select name="curso_id" value={cursoId} required onChange={(evento) => setCursoId(evento.target.value)}>
            <option value="">Selecione o curso</option>
            {cursos.map((curso) => <option key={curso.id} value={curso.id}>{curso.nome}</option>)}
          </select>
        </label>
        <label>Turma
          <select name="turma_id" key={cursoId} defaultValue={String(aluno.cursoId) === cursoId ? aluno.turmaId ?? '' : ''} required disabled={!cursoId}>
            <option value="">Selecione a turma</option>
            {turmas.filter((turma) => String(turma.curso_id) === cursoId).map((turma) => <option key={turma.id} value={turma.id}>{turma.nome} · {turma.ano}/{turma.semestre}</option>)}
          </select>
        </label>
      </div>}
      {acao === 'horas' && <>
        <p><strong>{projeto.titulo}</strong> · Estágio #{projeto.estagio_id} · {projeto.horas_solicitadas}h solicitadas</p>
        <label>Resultado
          <select name="status" value={decisaoProjeto} onChange={(evento) => setDecisaoProjeto(evento.target.value)} disabled={salvando}>
            <option value="HOMOLOGADO">Homologar</option>
            <option value="INDEFERIDO">Indeferir</option>
          </select>
        </label>
        {decisaoProjeto === 'HOMOLOGADO' && <label>Horas a homologar
          <input name="horas_homologadas" type="number" min="0.01" max={projeto.horas_solicitadas} step="0.01"
            defaultValue={projeto.horas_solicitadas} required disabled={salvando} />
        </label>}
        <label>Parecer com justificativa
          <textarea name="parecer" rows={3} required maxLength={2000} disabled={salvando} />
        </label>
      </>}
      {(cancelando || encerrando) && <p>
        Confirme o estágio <strong>#{estagio.id} — {estagio.empresa}</strong> de {aluno.nome}.
        {estagio.dataInicio && estagio.dataFim && ` Vigência: ${estagio.dataInicio} a ${estagio.dataFim}.`}
      </p>}
      {cancelando && <label>Parecer pedagógico
        <textarea name="justificativa_pedagogica" rows={4} required minLength={MINIMO_PARECER} maxLength={2000}
          disabled={salvando} aria-describedby="parecer-pedagogico-ajuda" />
        <span id="parecer-pedagogico-ajuda">Descreva o desvio ou a incompatibilidade com o PPC em pelo menos {MINIMO_PARECER} caracteres.</span>
      </label>}
      {encerrando && <label>Justificativa do encerramento
        <textarea name="motivo" rows={3} required maxLength={2000} disabled={salvando} />
      </label>}
      {acao === 'homologar' && <p>Confirme a homologação do estágio <strong>#{estagio.id} — {estagio.empresa}</strong> de {aluno.nome}. O sistema verifica os requisitos de conclusão e a carga curricular antes de liberar a certidão oficial.</p>}
      <div className="perfil-aluno-acoes">
        <button type="submit" disabled={salvando}
          className={`perfil-aluno-botao ${cancelando || encerrando ? 'perfil-aluno-botao-perigo' : 'perfil-aluno-botao-primario'}`}>
          {salvando ? 'Salvando…' : (confirmacoes[acao] ?? 'Salvar alterações')}
        </button>
        <button type="button" className="perfil-aluno-botao" onClick={aoCancelar} disabled={salvando}>Cancelar</button>
      </div>
    </form>
  );
}
