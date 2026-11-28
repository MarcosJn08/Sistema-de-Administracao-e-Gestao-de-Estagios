import React, { useState } from 'react';
import { X, Check } from 'lucide-react';
import { Row, Col } from 'react-bootstrap';
import { mensagemApi, modalidades, tiposEstagio } from '../../services/vagas.js';
import './ModalNovaVaga.css';

const nomesBeneficios = {
  valeTransporte: 'Vale-transporte', seguroVida: 'Seguro de vida',
  certificadoConclusao: 'Certificado de conclusão', recessoRemunerado: 'Recesso remunerado', assistenciaMedica: 'Assistência médica',
};

function ModalNovaVaga({ aberto, aoFechar, aoSalvar, vaga, cursos }) {
  const [titulo, setTitulo] = useState(vaga?.titulo ?? '');
  const [localizacao, setLocalizacao] = useState(vaga?.localizacao ?? '');
  const [tipoContrato, setTipoContrato] = useState(vaga?.tipo_estagio ?? 'nao_obrigatorio');
  const [modalidade, setModalidade] = useState(vaga?.modalidade ?? 'presencial');
  const [area, setArea] = useState(vaga?.area ?? '');
  const [cargaHoraria, setCargaHoraria] = useState(vaga?.carga_horaria_semanal ?? '');
  const [bolsaAuxilio, setBolsaAuxilio] = useState(vaga?.bolsa?.replace('.', ',') ?? '');
  const [cursoId, setCursoId] = useState(vaga?.curso_id ?? '');
  const [horario, setHorario] = useState(vaga?.horario ?? '');
  const [vagasDisponiveis, setVagasDisponiveis] = useState(vaga?.quantidade ?? '');
  const [curriculoObrigatorio, setCurriculoObrigatorio] = useState(vaga?.curriculo_obrigatorio ?? false);
  const [descricao, setDescricao] = useState(vaga?.descricao ?? '');
  const [erro, setErro] = useState('');
  const [salvando, setSalvando] = useState(false);

  const [competencias, setCompetencias] = useState(vaga?.requisitos ?? []);
  const [novaCompetencia, setNovaCompetencia] = useState('');

  const [beneficios, setBeneficios] = useState(() => Object.fromEntries(
    Object.entries(nomesBeneficios).map(([chave, nome]) => [chave, vaga?.beneficios.includes(nome) ?? false]),
  ));

  if (!aberto) return null;

  const alternarBeneficio = (chave) => {
    setBeneficios((prev) => ({ ...prev, [chave]: !prev[chave] }));
  };

  const adicionarCompetencia = (e) => {
    if (e.key === 'Enter' || e.key === ',') {
      e.preventDefault();
      const tagLimpa = novaCompetencia.trim().replace(',', '');
      if (tagLimpa && !competencias.includes(tagLimpa)) {
        setCompetencias([...competencias, tagLimpa]);
        setNovaCompetencia('');
      }
    }
  };

  const removerCompetencia = (tag) => {
    setCompetencias(competencias.filter((c) => c !== tag));
  };

  const lidarComSalvar = async (e) => {
    e.preventDefault();
    if (salvando) return;
    const valorBolsa = bolsaAuxilio.trim();
    const bolsa = valorBolsa ? Number(valorBolsa.includes(',') ? valorBolsa.replaceAll('.', '').replace(',', '.') : valorBolsa) : null;
    if (bolsa !== null && (!Number.isFinite(bolsa) || bolsa < 0)) { setErro('Informe uma bolsa válida.'); return; }
    const requisitos = [...competencias];
    if (novaCompetencia.trim() && !requisitos.includes(novaCompetencia.trim())) requisitos.push(novaCompetencia.trim());
    if (!requisitos.length) { setErro('Informe pelo menos um requisito ou competência.'); return; }
    const outrosBeneficios = (vaga?.beneficios ?? []).filter((nome) => !Object.values(nomesBeneficios).includes(nome));
    const campos = {
      titulo: titulo.trim(),
      area: area.trim(),
      localizacao: localizacao.trim(),
      tipo_estagio: tipoContrato,
      modalidade,
      carga_horaria_semanal: Number(cargaHoraria),
      bolsa,
      horario: horario.trim() || null,
      quantidade: Number(vagasDisponiveis),
      descricao: descricao.trim(),
      requisitos,
      beneficios: [...outrosBeneficios, ...Object.entries(nomesBeneficios).filter(([chave]) => beneficios[chave]).map(([, nome]) => nome)],
    };
    if (!vaga || Number(cursoId) !== vaga.curso_id) campos.curso_id = Number(cursoId);
    if (!vaga) campos.curriculo_obrigatorio = curriculoObrigatorio;
    setSalvando(true);
    setErro('');
    try {
      await aoSalvar(campos);
      aoFechar();
    } catch (falha) {
      setErro(mensagemApi(falha));
    } finally {
      setSalvando(false);
    }
  };
  const fechar = () => { if (!salvando) aoFechar(); };

  return (
    <div className="modal-vaga-overlay" onClick={fechar} role="dialog" aria-modal="true" aria-labelledby="titulo-modal-vaga">
      <div className="modal-vaga-container" onClick={(e) => e.stopPropagation()}>
        <div className="modal-vaga-header">
          <div>
            <h2 className="modal-vaga-title" id="titulo-modal-vaga">{vaga ? 'Editar Vaga' : 'Criar Nova Vaga'}</h2>
            <p className="modal-vaga-subtitle">Preencha os dados da vaga de estágio</p>
          </div>
          <button
            type="button"
            className="modal-vaga-close"
            onClick={fechar}
            disabled={salvando}
            aria-label="Fechar diálogo"
          >
            <X size={18} />
          </button>
        </div>

        <div className="modal-vaga-body">
          {erro && <p className="alert alert-danger" role="alert">{erro}</p>}
          {cursos.erro && <p role="alert">{mensagemApi(cursos.erro)} <button type="button" className="btn btn-link" onClick={cursos.recarregar}>Recarregar cursos</button></p>}
          <form id="form-vaga-empresa" onSubmit={lidarComSalvar}>
            <h3 className="secao-titulo">Informações Básicas</h3>

            <div className="mb-3">
              <label className="form-label-custom" htmlFor="titulo-vaga">Título da Vaga</label>
              <input
                id="titulo-vaga"
                required minLength={3} maxLength={160}
                type="text"
                className="form-input-custom"
                placeholder="ex: Desenvolvedor Backend"
                value={titulo}
                onChange={(e) => setTitulo(e.target.value)}
                autoFocus
              />
            </div>

            <Row className="g-3 mb-3">
              <Col xs={12} md={6}>
                <label className="form-label-custom" htmlFor="localizacao-vaga">Localização</label>
                <input
                  id="localizacao-vaga" required maxLength={120}
                  type="text"
                  className="form-input-custom"
                  placeholder="ex: Almenara - MG"
                  value={localizacao}
                  onChange={(e) => setLocalizacao(e.target.value)}
                />
              </Col>
              <Col xs={12} md={6}>
                <label className="form-label-custom">Tipo de Contrato</label>
                <select
                  className="form-input-custom"
                  value={tipoContrato}
                  onChange={(e) => setTipoContrato(e.target.value)}
                >
                  {Object.entries(tiposEstagio).map(([valor, nome]) => <option key={valor} value={valor}>{nome}</option>)}
                </select>
              </Col>
            </Row>

            <Row className="g-3 mb-3">
              <Col xs={12} md={6}>
                <label className="form-label-custom">Modalidade</label>
                <select
                  className="form-input-custom"
                  value={modalidade}
                  onChange={(e) => setModalidade(e.target.value)}
                >
                  {Object.entries(modalidades).map(([valor, nome]) => <option key={valor} value={valor}>{nome}</option>)}
                </select>
              </Col>
              <Col xs={12} md={6}>
                <label className="form-label-custom" htmlFor="area-vaga">Área</label>
                <input
                  id="area-vaga" required maxLength={100}
                  type="text"
                  className="form-input-custom"
                  placeholder="ex: Análise e Desenvolvimento de Sistemas"
                  value={area}
                  onChange={(e) => setArea(e.target.value)}
                />
              </Col>
            </Row>

            <Row className="g-3 mb-3">
              <Col xs={12} md={6}>
                <label className="form-label-custom" htmlFor="carga-vaga">Carga Horária Semanal</label>
                <input
                  id="carga-vaga" type="number" required min={1} max={40}
                  className="form-input-custom"
                  placeholder="ex: 30"
                  value={cargaHoraria}
                  onChange={(e) => setCargaHoraria(e.target.value)}
                />
              </Col>
              <Col xs={12} md={6}>
                <label className="form-label-custom">Bolsa-Auxílio</label>
                <div className="input-com-prefixo">
                  <span className="prefixo-moeda">R$</span>
                  <input
                    type="text"
                    className="form-input-custom input-sem-borda"
                    placeholder="1.200,00"
                    value={bolsaAuxilio}
                    onChange={(e) => setBolsaAuxilio(e.target.value)}
                  />
                </div>
              </Col>
            </Row>

            <Row className="g-3 mb-3">
              <Col xs={12} md={6}>
                <label className="form-label-custom" htmlFor="curso-vaga">Curso</label>
                <select id="curso-vaga" required className="form-input-custom" value={cursoId} onChange={(e) => setCursoId(e.target.value)}>
                  <option value="">{cursos.carregando ? 'Carregando cursos…' : 'Selecione o curso'}</option>
                  {vaga && !cursos.dados?.some((curso) => curso.id === vaga.curso_id) && <option value={vaga.curso_id}>{vaga.curso}</option>}
                  {cursos.dados?.map(({ id, nome }) => <option key={id} value={id}>{nome}</option>)}
                </select>
              </Col>
              <Col xs={12} md={6}>
                <label className="form-label-custom" htmlFor="horario-vaga">Horário (opcional)</label>
                <input id="horario-vaga" className="form-input-custom" maxLength={120} placeholder="ex: 14h às 18h"
                  value={horario} onChange={(e) => setHorario(e.target.value)} />
              </Col>
            </Row>

            <div className="mb-4">
              <label className="form-label-custom" htmlFor="quantidade-vaga">Vagas Disponíveis</label>
              <input
                id="quantidade-vaga" type="number" required min={1} max={1000}
                className="form-input-custom"
                placeholder="ex: 3"
                value={vagasDisponiveis}
                onChange={(e) => setVagasDisponiveis(e.target.value)}
              />
            </div>

            <h3 className="secao-titulo">Descrição das Atividades</h3>
            <div className="mb-4">
              <textarea
                aria-label="Descrição das atividades" required maxLength={5000}
                className="form-input-custom"
                rows={3}
                placeholder="Descreva as atividades que o estagiário irá realizar..."
                value={descricao}
                onChange={(e) => setDescricao(e.target.value)}
              />
            </div>

            <h3 className="secao-titulo">Requisitos & Competências</h3>
            <div className="mb-3">
              <div className="tags-input-container">
                {competencias.map((tag) => (
                  <span key={tag} className="tag-badge">
                    {tag}
                    <button
                      type="button"
                      className="tag-badge-remover"
                      onClick={() => removerCompetencia(tag)}
                      aria-label={`Remover ${tag}`}
                    >
                      ×
                    </button>
                  </span>
                ))}
                <input
                  type="text"
                  className="tag-input-inline"
                  placeholder="Adicionar competência..."
                  value={novaCompetencia}
                  onChange={(e) => setNovaCompetencia(e.target.value)}
                  onKeyDown={adicionarCompetencia}
                />
              </div>
            </div>

            <div className="form-check mb-4">
              <input id="curriculo-obrigatorio-vaga" type="checkbox" className="form-check-input"
                checked={curriculoObrigatorio} disabled={Boolean(vaga || salvando)}
                aria-describedby="curriculo-vaga-ajuda" onChange={(e) => setCurriculoObrigatorio(e.target.checked)} />
              <label className="form-check-label" htmlFor="curriculo-obrigatorio-vaga">Exigir currículo em PDF</label>
              <div id="curriculo-vaga-ajuda" className="form-text">
                {vaga ? 'Esta opção foi definida na criação da vaga.' : 'Se desmarcado, o aluno poderá se candidatar sem anexar o currículo.'}
              </div>
            </div>

            <h3 className="secao-titulo">Benefícios</h3>
            <div className="beneficios-grid mb-2">
              <div
                className={`checkbox-custom-item ${beneficios.valeTransporte ? 'checked' : ''}`}
                onClick={() => alternarBeneficio('valeTransporte')}
              >
                <div className="checkbox-custom-box">
                  {beneficios.valeTransporte && <Check size={13} strokeWidth={3} />}
                </div>
                <span>Vale-transporte</span>
              </div>

              <div
                className={`checkbox-custom-item ${beneficios.seguroVida ? 'checked' : ''}`}
                onClick={() => alternarBeneficio('seguroVida')}
              >
                <div className="checkbox-custom-box">
                  {beneficios.seguroVida && <Check size={13} strokeWidth={3} />}
                </div>
                <span>Seguro de vida</span>
              </div>

              <div
                className={`checkbox-custom-item ${beneficios.certificadoConclusao ? 'checked' : ''}`}
                onClick={() => alternarBeneficio('certificadoConclusao')}
              >
                <div className="checkbox-custom-box">
                  {beneficios.certificadoConclusao && <Check size={13} strokeWidth={3} />}
                </div>
                <span>Certificado de conclusão</span>
              </div>

              <div
                className={`checkbox-custom-item ${beneficios.recessoRemunerado ? 'checked' : ''}`}
                onClick={() => alternarBeneficio('recessoRemunerado')}
              >
                <div className="checkbox-custom-box">
                  {beneficios.recessoRemunerado && <Check size={13} strokeWidth={3} />}
                </div>
                <span>Recesso remunerado</span>
              </div>

              <div
                className={`checkbox-custom-item ${beneficios.assistenciaMedica ? 'checked' : ''}`}
                onClick={() => alternarBeneficio('assistenciaMedica')}
              >
                <div className="checkbox-custom-box">
                  {beneficios.assistenciaMedica && <Check size={13} strokeWidth={3} />}
                </div>
                <span>Assistência médica</span>
              </div>
            </div>
          </form>
        </div>

        <div className="modal-vaga-footer">
          <button type="button" className="btn-modal-cancelar" disabled={salvando} onClick={fechar}>
            Cancelar
          </button>
          <button type="submit" form="form-vaga-empresa" className="btn-modal-publicar" disabled={salvando || (!vaga && !cursos.dados?.length)}>
            {salvando ? 'Salvando…' : vaga ? 'Salvar alterações' : 'Salvar rascunho'}
          </button>
        </div>
      </div>
    </div>
  );
}

export default ModalNovaVaga;
