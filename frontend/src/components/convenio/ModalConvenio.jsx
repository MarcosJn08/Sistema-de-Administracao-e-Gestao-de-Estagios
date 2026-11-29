import { useState } from 'react';
import { Modal } from 'react-bootstrap';
import { Building2 } from 'lucide-react';
import Button from '../Button/Button.jsx';
import { validarDocumentoCadastro } from '../../utils/cadastroEmpresa.js';
import { mensagemApi } from '../../services/vagas.js';
import './ModalConvenio.css';

export default function ModalConvenio({ convenio, modo, aoSalvar, aoFechar }) {
  const [erro, setErro] = useState('');
  const [salvando, setSalvando] = useState(false);
  const renovar = modo === 'renovar';
  const fechar = () => { if (!salvando) aoFechar(); };

  async function salvar(evento) {
    evento.preventDefault();
    if (salvando) return;
    const dados = new FormData(evento.currentTarget);
    if (renovar) {
      const falha = validarDocumentoCadastro(dados.get('termo_renovacao'), true);
      if (falha) { setErro(falha); return; }
    }
    setErro('');
    setSalvando(true);
    try {
      await aoSalvar(dados);
      aoFechar();
    } catch (error) {
      setErro(mensagemApi(error));
    } finally {
      setSalvando(false);
    }
  }

  return (
    <Modal show onHide={fechar} centered className="modal-convenio" aria-labelledby="modal-convenio-titulo">
      <Modal.Header closeButton={!salvando} closeLabel="Fechar">
        <Modal.Title as="h2" id="modal-convenio-titulo"><Building2 size={21} aria-hidden="true" />
          {renovar ? 'Renovar convênio' : 'Editar número do processo'}
        </Modal.Title>
      </Modal.Header>
      <Modal.Body>
        <p>{convenio.razaoSocial} · {convenio.documento}</p>
        {erro && <p className="modal-convenio-erro" role="alert">{erro}</p>}
        <form id="form-convenio" className="modal-convenio-formulario" onSubmit={salvar}>
          {renovar ? <label className="modal-convenio-campo-largo">Termo de renovação assinado (PDF de até 5 MB)
            <input name="termo_renovacao" type="file" accept=".pdf,application/pdf" required disabled={salvando} />
          </label> : <label className="modal-convenio-campo-largo">Número do processo (opcional)
            <input name="numero_processo" defaultValue={convenio.processo ?? ''} maxLength={80} disabled={salvando} />
          </label>}
        </form>
        {renovar && <p className="small text-secondary mt-3 mb-0">Vencimento atual: {convenio.vencimento}. A nova vigência é calculada pelo sistema.</p>}
      </Modal.Body>
      <Modal.Footer>
        <Button tipo="botao-acao-contorno" disabled={salvando} onClick={fechar}>Cancelar</Button>
        <button type="submit" form="form-convenio" disabled={salvando} className="botao-sage-verde">
          {salvando ? 'Salvando…' : renovar ? 'Confirmar renovação' : 'Salvar alterações'}
        </button>
      </Modal.Footer>
    </Modal>
  );
}
