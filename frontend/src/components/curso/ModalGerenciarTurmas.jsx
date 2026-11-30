import { useEffect, useState } from 'react';
import { Modal, Table } from 'react-bootstrap';
import api from '../../services/api.js';

const inicial = () => ({ curso_id: '', nome: '', ano: new Date().getFullYear(), semestre: 1, turno: 'matutino', status: 'ativa' });

async function listarTudo(url) {
  const itens = [];
  let pagina = 1;
  let paginas = 1;
  do {
    const { data } = await api.get(url, { params: { per_page: 100, page: pagina } });
    const paginador = data.data;
    itens.push(...(Array.isArray(paginador) ? paginador : paginador?.data ?? []));
    paginas = paginador?.last_page ?? data.meta?.last_page ?? 1;
    pagina += 1;
  } while (pagina <= paginas);
  return itens;
}

export default function ModalGerenciarTurmas({ aberto, aoFechar, aoAtualizar }) {
  const [cursos, setCursos] = useState([]);
  const [turmas, setTurmas] = useState([]);
  const [form, setForm] = useState(inicial);
  const [editando, setEditando] = useState(null);
  const [carregando, setCarregando] = useState(false);
  const [salvando, setSalvando] = useState(false);
  const [erro, setErro] = useState('');
  const [mensagem, setMensagem] = useState('');

  useEffect(() => {
    if (!aberto) return;
    let ativo = true;
    setCarregando(true);
    setErro('');
    Promise.all([listarTudo('/cursos'), listarTudo('/turmas')])
      .then(([listaCursos, listaTurmas]) => {
        if (!ativo) return;
        setCursos(listaCursos);
        setTurmas(listaTurmas);
      })
      .catch((falha) => { if (ativo) setErro(falha.message || 'Não foi possível carregar as turmas.'); })
      .finally(() => { if (ativo) setCarregando(false); });
    return () => { ativo = false; };
  }, [aberto]);

  function editar(turma) {
    setEditando(turma.id);
    setForm({ curso_id: String(turma.curso_id), nome: turma.nome, ano: turma.ano,
      semestre: turma.semestre, turno: turma.turno || 'matutino', status: turma.status || 'ativa' });
    setErro('');
    setMensagem('');
  }

  function cancelar() { setEditando(null); setForm(inicial()); setErro(''); }

  async function salvar(evento) {
    evento.preventDefault();
    setSalvando(true);
    setErro('');
    setMensagem('');
    try {
      const dados = { nome: form.nome.trim(), ano: Number(form.ano), semestre: Number(form.semestre),
        turno: form.turno, status: form.status };
      if (editando) await api.patch(`/turmas/${editando}`, dados);
      else await api.post('/turmas', { ...dados, curso_id: Number(form.curso_id) });
      setTurmas(await listarTudo('/turmas'));
      setMensagem(editando ? 'Turma atualizada.' : 'Turma cadastrada.');
      cancelar();
      aoAtualizar?.();
    } catch (falha) {
      setErro(Object.values(falha.errors ?? {}).flat().join(' ') || falha.message || 'Não foi possível salvar a turma.');
    } finally { setSalvando(false); }
  }

  const nomesCursos = new Map(cursos.map((curso) => [Number(curso.id), curso.nome]));
  const cursosAtivos = cursos.filter((curso) => curso.status === 'ativo');

  return <Modal show={aberto} onHide={aoFechar} centered scrollable size="lg">
    <Modal.Header closeButton><Modal.Title>Gerenciar turmas</Modal.Title></Modal.Header>
    <Modal.Body>
      {erro && <p className="alert alert-danger" role="alert">{erro}</p>}
      {mensagem && <p className="alert alert-success" role="status">{mensagem}</p>}
      {carregando ? <p>Carregando cursos e turmas…</p> : <>
        <form onSubmit={salvar} className="border rounded p-3 mb-4 bg-light">
          <h3 className="h6">{editando ? 'Editar turma' : 'Cadastrar turma'}</h3>
          <div className="row g-3">
            <label className="col-12 col-md-6">Curso *
              <select className="form-select" required disabled={Boolean(editando)} value={form.curso_id}
                onChange={(e) => setForm((atual) => ({ ...atual, curso_id: e.target.value }))}>
                <option value="">Selecione o curso</option>
                {editando && !cursosAtivos.some((curso) => String(curso.id) === form.curso_id) &&
                  <option value={form.curso_id}>{nomesCursos.get(Number(form.curso_id)) || 'Curso vinculado'}</option>}
                {cursosAtivos.map((curso) => <option key={curso.id} value={curso.id}>{curso.nome}</option>)}
              </select>
            </label>
            <label className="col-12 col-md-6">Nome da turma *
              <input className="form-control" required maxLength={255} placeholder="Ex.: ADS 2026.1" value={form.nome}
                onChange={(e) => setForm((atual) => ({ ...atual, nome: e.target.value }))} />
            </label>
            <label className="col-6 col-md-3">Ano *
              <input className="form-control" required type="number" min="2000" max="2200" value={form.ano}
                onChange={(e) => setForm((atual) => ({ ...atual, ano: e.target.value }))} />
            </label>
            <label className="col-6 col-md-3">Semestre *
              <select className="form-select" value={form.semestre} onChange={(e) => setForm((atual) => ({ ...atual, semestre: e.target.value }))}>
                <option value="1">1º semestre</option><option value="2">2º semestre</option>
              </select>
            </label>
            <label className="col-6 col-md-3">Turno
              <select className="form-select" value={form.turno} onChange={(e) => setForm((atual) => ({ ...atual, turno: e.target.value }))}>
                <option value="matutino">Matutino</option><option value="vespertino">Vespertino</option><option value="noturno">Noturno</option>
              </select>
            </label>
            <label className="col-6 col-md-3">Situação
              <select className="form-select" value={form.status} onChange={(e) => setForm((atual) => ({ ...atual, status: e.target.value }))}>
                <option value="ativa">Ativa</option><option value="encerrada">Encerrada</option>
              </select>
            </label>
          </div>
          <div className="d-flex gap-2 mt-3">
            <button className="btn btn-success" type="submit" disabled={salvando || (!editando && !cursosAtivos.length)}>{salvando ? 'Salvando…' : editando ? 'Salvar alterações' : 'Cadastrar turma'}</button>
            {editando && <button className="btn btn-outline-secondary" type="button" onClick={cancelar} disabled={salvando}>Cancelar edição</button>}
          </div>
        </form>
        <div className="table-responsive"><Table hover className="align-middle"><thead><tr><th>Turma</th><th>Curso</th><th>Ano / semestre</th><th>Turno</th><th>Situação</th><th>Ações</th></tr></thead><tbody>
          {turmas.map((turma) => <tr key={turma.id}><td>{turma.nome}</td><td>{nomesCursos.get(Number(turma.curso_id)) || `Curso #${turma.curso_id}`}</td>
            <td>{turma.ano}.{turma.semestre}</td><td>{turma.turno || '—'}</td><td>{turma.status}</td>
            <td><button className="btn btn-sm btn-outline-success" type="button" onClick={() => editar(turma)}>Editar</button></td></tr>)}
          {!turmas.length && <tr><td colSpan={6}>Nenhuma turma cadastrada.</td></tr>}
        </tbody></Table></div>
      </>}
    </Modal.Body>
  </Modal>;
}
