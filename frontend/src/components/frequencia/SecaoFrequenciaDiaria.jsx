import { useCallback, useEffect, useState } from 'react';
import { Alert, Table } from 'react-bootstrap';
import api from '../../services/api.js';

const hoje = () => new Date().toLocaleDateString('sv-SE');
const camposIniciais = (inicio, termino) => ({
  data: inicio && hoje() < inicio ? inicio : termino && hoje() > termino ? termino : hoje(),
  hora_entrada: '', hora_saida: '', segunda_entrada: '', segunda_saida: '',
});

export default function SecaoFrequenciaDiaria({ estagioId, empresa = false, dataInicio, dataTermino, aoAtualizar }) {
  const [registros, setRegistros] = useState([]);
  const [totais, setTotais] = useState({ registradas: 0, computadas: 0 });
  const [campos, setCampos] = useState(() => camposIniciais(dataInicio, dataTermino));
  const [erro, setErro] = useState('');
  const [salvando, setSalvando] = useState(false);
  const carregar = useCallback(async () => {
    try {
      const todos = [];
      let pagina = 1;
      let paginas = 1;
      do {
        const { data } = await api.get(`/estagios/${estagioId}/frequencias`, { params: { per_page: 100, page: pagina } });
        if (pagina === 1) setTotais({ registradas: Number(data.data.horas_registradas ?? 0), computadas: Number(data.data.horas_cumpridas ?? 0) });
        todos.push(...(data.data.frequencias.data ?? []));
        paginas = data.data.frequencias.last_page ?? 1;
        pagina += 1;
      } while (pagina <= paginas);
      setRegistros(todos);
      setErro('');
    } catch (falha) { setErro(falha.message); }
  }, [estagioId]);

  useEffect(() => { carregar(); }, [carregar]);
  useEffect(() => { setCampos(camposIniciais(dataInicio, dataTermino)); }, [estagioId, dataInicio, dataTermino]);

  async function registrar(evento) {
    evento.preventDefault();
    setSalvando(true);
    setErro('');
    try {
      await api.post(`/estagios/${estagioId}/frequencias`, campos);
      setCampos(camposIniciais(dataInicio, dataTermino));
      await carregar();
      aoAtualizar?.();
    } catch (falha) { setErro(Object.values(falha.errors ?? {}).flat().join(' ') || falha.message); }
    finally { setSalvando(false); }
  }

  async function baixar() {
    try {
      const { data } = await api.get(`/estagios/${estagioId}/controle-frequencia`, { responseType: 'blob' });
      const url = URL.createObjectURL(data);
      const link = document.createElement('a');
      link.href = url;
      link.download = `controle-frequencia-${estagioId}.pdf`;
      link.click();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (falha) { setErro(falha.message); }
  }

  return <section className="cartao-sage p-4 mb-4">
    <div className="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
      <div><h2 className="cartao-sage-titulo mb-1">Controle de frequência</h2><p className="text-secondary mb-0">Presenças confirmadas pela empresa aparecem no documento e no progresso.</p></div>
      <button type="button" className="btn btn-outline-success" onClick={baixar}>Baixar controle em PDF</button>
    </div>
    {erro && <Alert variant="danger">{erro}</Alert>}
    <p className="text-secondary mb-3">Horas registradas: {totais.registradas} h · Horas computadas no TCE: {totais.computadas} h</p>
    {empresa && <form onSubmit={registrar} className="row g-2 align-items-end mb-4">
      {[['data', 'Data', 'date'], ['hora_entrada', 'Entrada', 'time'], ['hora_saida', 'Saída', 'time'], ['segunda_entrada', 'Segunda entrada', 'time'], ['segunda_saida', 'Segunda saída', 'time']].map(([chave, rotulo, tipo]) =>
        <label className="col-12 col-md" key={chave}>{rotulo}<input className="form-control" type={tipo} value={campos[chave]}
          min={tipo === 'date' ? dataInicio : undefined}
          max={tipo === 'date' ? dataTermino : undefined}
          required={['data', 'hora_entrada', 'hora_saida'].includes(chave)}
          onChange={(evento) => setCampos((atual) => ({ ...atual, [chave]: evento.target.value }))} /></label>)}
      <div className="col-12 col-md-auto"><button className="btn btn-success" disabled={salvando}>{salvando ? 'Salvando…' : 'Registrar presença'}</button></div>
    </form>}
    <div className="table-responsive"><Table striped className="mb-0"><thead><tr><th>Data</th><th>Entrada</th><th>Saída</th><th>Entrada 2</th><th>Saída 2</th><th>Horas</th></tr></thead><tbody>
      {registros.map((item) => <tr key={item.id}><td>{new Date(`${item.data.slice(0, 10)}T12:00:00Z`).toLocaleDateString('pt-BR', { timeZone: 'UTC' })}</td>
        <td>{item.hora_entrada?.slice(0, 5)}</td><td>{item.hora_saida?.slice(0, 5)}</td><td>{item.segunda_entrada?.slice(0, 5) || '—'}</td><td>{item.segunda_saida?.slice(0, 5) || '—'}</td><td>{item.horas_diarias} h</td></tr>)}
      {!registros.length && <tr><td colSpan={6}>Nenhuma presença registrada.</td></tr>}
    </tbody></Table></div>
  </section>;
}
