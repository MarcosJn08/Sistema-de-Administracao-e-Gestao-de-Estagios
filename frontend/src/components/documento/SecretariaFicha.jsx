import { useState } from 'react';
import { Alert } from 'react-bootstrap';
import api from '../../services/api.js';

export default function SecretariaFicha({ ficha, aoAtualizarArquivo }) {
  const [parecer, setParecer] = useState(ficha.secretaria || {});
  const [temArquivo, setTemArquivo] = useState(ficha.tem_arquivo_direcao);
  const [arquivo, setArquivo] = useState(null);
  const [ocupado, setOcupado] = useState(false);
  const [aviso, setAviso] = useState(null);
  const editavel = ficha.podeAvaliar;
  const url = ficha.download;

  const alterar = (campo, valor) => setParecer((atual) => ({ ...atual, [campo]: valor }));
  async function executar(acao) {
    setOcupado(true);
    setAviso(null);
    try {
      await acao();
    } catch (erro) {
      setAviso({ variante: 'danger', texto: Object.values(erro.errors || {}).flat().join(' ') || erro.message });
    } finally {
      setOcupado(false);
    }
  }

  function salvarParecer() {
    return executar(async () => {
      await api.patch(ficha.analise, { secretaria: {
        situacao: parecer.situacao,
        data: parecer.data || null,
        dependencias: parecer.situacao === 'DEPENDENCIA' ? parecer.dependencias : null,
      } });
      setAviso({ variante: 'success', texto: 'Parecer da Secretaria salvo.' });
    });
  }

  function anexar(evento) {
    evento.preventDefault();
    if (!arquivo) return;
    const formulario = evento.currentTarget;
    const dados = new FormData();
    dados.append('arquivo', arquivo);
    executar(async () => {
      await api.post(url, dados);
      setTemArquivo(true);
      aoAtualizarArquivo();
      setArquivo(null);
      formulario.reset();
      setAviso({ variante: 'success', texto: 'Documento atualizado. A prévia já mostra o novo PDF.' });
    });
  }

  function baixar(versao) {
    return executar(async () => {
      const { data } = await api.get(url, { params: { [versao]: 1 }, responseType: 'blob' });
      const objeto = URL.createObjectURL(data);
      const link = document.createElement('a');
      link.href = objeto;
      link.download = `ficha-matricula-${versao}-${ficha.id}.pdf`;
      link.click();
      setTimeout(() => URL.revokeObjectURL(objeto), 1000);
    });
  }

  return <section className="border rounded p-3 mb-3" aria-labelledby="secretaria-ficha-titulo">
    <h3 id="secretaria-ficha-titulo" className="h6">Campo reservado à Secretaria do Curso</h3>
    {aviso && <Alert variant={aviso.variante} role="status">{aviso.texto}</Alert>}
    <fieldset disabled={!editavel || ocupado}>
      <label className="d-block mb-2">Parecer
        <select className="form-select" value={parecer.situacao || ''} onChange={(evento) => alterar('situacao', evento.target.value)}>
          <option value="">Selecione</option>
          <option value="MATRICULADO">Aluno regularmente matriculado</option>
          <option value="INTEGRALIZADO">Carga horária do curso integralizada</option>
          <option value="DEPENDENCIA">Aluno em regime de dependência</option>
        </select>
      </label>
      {parecer.situacao === 'DEPENDENCIA' && <label className="d-block mb-2">Dependências
        <textarea className="form-control" maxLength={500} value={parecer.dependencias || ''}
          onChange={(evento) => alterar('dependencias', evento.target.value)} />
      </label>}
      <label className="d-block mb-2">Data do parecer
        <input className="form-control" type="date" value={parecer.data || ''} onChange={(evento) => alterar('data', evento.target.value)} />
      </label>
      {editavel && <button type="button" className="btn btn-outline-success" disabled={!parecer.situacao}
        onClick={salvarParecer}>Salvar parecer</button>}
    </fieldset>
    {editavel && <form className="mt-3" onSubmit={anexar}>
      <label className="d-block mb-2">Anexar PDF da Direção (até 10 MB)
        <input className="form-control" type="file" accept="application/pdf,.pdf" required disabled={ocupado}
          onChange={(evento) => setArquivo(evento.target.files?.[0] || null)} />
      </label>
      <button type="submit" className="btn btn-success" disabled={!arquivo || ocupado}>{ocupado ? 'Atualizando…' : 'Atualizar'}</button>
    </form>}
    <div className="d-flex flex-wrap gap-2 mt-3">
      <button type="button" className="btn btn-outline-success" disabled={ocupado} onClick={() => baixar('gerado')}>Baixar ficha gerada</button>
      {temArquivo && <button type="button" className="btn btn-outline-success" disabled={ocupado} onClick={() => baixar('direcao')}>Baixar PDF da Direção</button>}
    </div>
  </section>;
}
