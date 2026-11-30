import React, { useState } from 'react';
import { X, Check } from 'lucide-react';
import { Row, Col } from 'react-bootstrap';
import { mensagemApi, modalidades, tiposEstagio } from '../../services/vagas.js';
import { mascararTelefone } from '../../utils/cadastroEmpresa.js';
import './ModalNovaVaga.css';

const nomesBeneficios = {
  valeTransporte: 'Vale-transporte', seguroVida: 'Seguro de vida',
  certificadoConclusao: 'Certificado de conclusão', recessoRemunerado: 'Recesso remunerado', assistenciaMedica: 'Assistência médica',
};

function contarDiasUteis(inicio, termino) {
  if (!inicio || !termino || termino < inicio) return 0;
  let dias = 0;
  for (let data = new Date(`${inicio}T12:00:00Z`), fim = new Date(`${termino}T12:00:00Z`); data <= fim; data.setUTCDate(data.getUTCDate() + 1)) {
    if (data.getUTCDay() !== 0 && data.getUTCDay() !== 6) dias++;
  }
  return dias;
}

function ModalNovaVaga({ aberto, aoFechar, aoSalvar, vaga, cursos, supervisores, convenio }) {
  const [titulo, setTitulo] = useState(vaga?.titulo ?? '');
  const [localizacao, setLocalizacao] = useState(vaga?.localizacao ?? '');
  const [tipoContrato, setTipoContrato] = useState(vaga?.tipo_estagio ?? 'nao_obrigatorio');
  const [modalidade, setModalidade] = useState(vaga?.modalidade ?? 'presencial');
  const [area, setArea] = useState(vaga?.area ?? '');
  const [cargaHoraria, setCargaHoraria] = useState(vaga?.carga_horaria_semanal ?? '');
  const [bolsaAuxilio, setBolsaAuxilio] = useState(vaga?.bolsa == null ? '' : Number(vaga.bolsa).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
  const [cursoId, setCursoId] = useState(vaga?.curso_id ?? '');
  const [horario, setHorario] = useState(vaga?.horario ?? '');
  const [inicioPrevisto, setInicioPrevisto] = useState(vaga?.data_inicio_prevista ?? '');
  const [terminoPrevisto, setTerminoPrevisto] = useState(vaga?.data_termino_prevista ?? '');
  const [horasDiarias, setHorasDiarias] = useState(vaga?.carga_horaria_diaria ?? '');
  const metaHoras = horasDiarias && inicioPrevisto && terminoPrevisto
    ? Math.round(contarDiasUteis(inicioPrevisto, terminoPrevisto) * Number(horasDiarias) * 100) / 100 : '';
  const [supervisor, setSupervisor] = useState(() => Object.fromEntries(
    ['nome', 'cargo', 'formacao', 'telefone', 'email'].map(campo => [campo, vaga?.supervisor?.[campo] ?? '']),
  ));
  const [supervisorId, setSupervisorId] = useState(vaga?.supervisor_empresa_id ? String(vaga.supervisor_empresa_id) : '');
  const [vagasDisponiveis, setVagasDisponiveis] = useState(vaga?.quantidade ?? '');
  const [curriculoObrigatorio, setCurriculoObrigatorio] = useState(vaga?.curriculo_obrigatorio ?? false);
  const [descricao, setDescricao] = useState(vaga?.descricao ?? '');
  const [atividadesPrincipais, setAtividadesPrincipais] = useState(vaga?.atividades_principais ?? '');
  const [numeroApolice, setNumeroApolice] = useState(vaga?.numero_apolice ?? '');
  const [nomeSeguradora, setNomeSeguradora] = useState(vaga?.nome_seguradora ?? '');
  const [erro, setErro] = useState('');
  const [salvando, setSalvando] = useState(false);

  const [competencias, setCompetencias] = useState(vaga?.requisitos ?? []);
  const [novaCompetencia, setNovaCompetencia] = useState('');

  const [beneficios, setBeneficios] = useState(() => Object.fromEntries(
    Object.entries(nomesBeneficios).map(([chave, nome]) => [chave, vaga?.beneficios.includes(nome) ?? false]),
  ));

  if (!aberto) return null;
  const supervisoresCadastrados = supervisores.dados ?? [];
  const selecionado = supervisorId || (!vaga && !supervisores.carregando && !supervisores.erro
    ? supervisoresCadastrados.length === 1 ? String(supervisoresCadastrados[0].id) : supervisoresCadastrados.length === 0 ? 'novo' : '' : '');
  const cadastrarSupervisor = selecionado === 'novo' || (!supervisores.carregando && supervisoresCadastrados.length === 0);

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
    if (!convenio?.data_inicio || !convenio?.data_vencimento || inicioPrevisto < convenio.data_inicio || terminoPrevisto > convenio.data_vencimento) {
      setErro('As datas previstas devem estar dentro da vigência do convênio.'); return;
    }
    if (Number(horasDiarias) <= 0 || Number(horasDiarias) > 8) { setErro('Informe até 8 horas por dia.'); return; }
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
      carga_horaria_semanal: Number(horasDiarias) * 5,
      bolsa,
      horario: horario.trim() || null,
      data_inicio_prevista: inicioPrevisto,
      data_termino_prevista: terminoPrevisto,
      carga_horaria_diaria: Number(horasDiarias),
      meta_horas_tce: Number(metaHoras),
      ...(cadastrarSupervisor
        ? { supervisor: Object.fromEntries(Object.entries(supervisor).map(([campo, valor]) => [campo, valor.trim()])) }
        : { supervisor_empresa_id: Number(selecionado) }),
      quantidade: Number(vagasDisponiveis),
      descricao: descricao.trim(),
      atividades_principais: atividadesPrincipais.trim(),
      numero_apolice: numeroApolice.trim(),
      nome_seguradora: nomeSeguradora.trim(),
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
          {supervisores.erro && <p role="alert">{mensagemApi(supervisores.erro)} <button type="button" className="btn btn-link" onClick={supervisores.recarregar}>Recarregar supervisores</button></p>}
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
                <label className="form-label-custom">Bolsa-Auxílio</label>
                <div className="input-com-prefixo">
                  <span className="prefixo-moeda">R$</span>
                  <input
                    type="text"
                    className="form-input-custom input-sem-borda"
                    maxLength={13}
                    placeholder="1.200,00"
                    value={bolsaAuxilio}
                    inputMode="decimal"
                    onChange={(e) => setBolsaAuxilio(e.target.value.replace(/[^\d,.]/g, '').slice(0, 13))}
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

            <h3 className="secao-titulo">Dados para o estágio</h3>
            <p className="text-secondary small">Esses dados serão usados quando um candidato for aprovado. Os dados da empresa vêm do cadastro já realizado.</p>
            <Row className="g-3 mb-3">
              <Col xs={12} md={6}><label className="form-label-custom" htmlFor="inicio-previsto-vaga">Início previsto</label>
                <input id="inicio-previsto-vaga" type="date" required min={convenio?.data_inicio} max={convenio?.data_vencimento} className="form-input-custom" value={inicioPrevisto} onChange={e => setInicioPrevisto(e.target.value)} /></Col>
              <Col xs={12} md={6}><label className="form-label-custom" htmlFor="termino-previsto-vaga">Término previsto</label>
                <input id="termino-previsto-vaga" type="date" required min={inicioPrevisto || convenio?.data_inicio} max={convenio?.data_vencimento} className="form-input-custom" value={terminoPrevisto} onChange={e => setTerminoPrevisto(e.target.value)} /></Col>
              <Col xs={12} md={6}><label className="form-label-custom" htmlFor="horas-diarias-vaga">Horas por dia</label>
                <input id="horas-diarias-vaga" type="number" min="0.2" max="8" step="0.01" required placeholder="Ex.: 6" className="form-input-custom" value={horasDiarias} onChange={e => { setHorasDiarias(e.target.value); setCargaHoraria(e.target.value ? Number(e.target.value) * 5 : ''); }} /></Col>
              <Col xs={12} md={6}><label className="form-label-custom" htmlFor="carga-vaga">Horas por semana (5 dias)</label>
                <input id="carga-vaga" type="number" readOnly className="form-input-custom" placeholder="Calculado pelas horas diárias" value={cargaHoraria} /></Col>
              <Col xs={12} md={6}><label className="form-label-custom" htmlFor="meta-horas-vaga">Total de horas do TCE</label>
                <input id="meta-horas-vaga" type="number" readOnly className="form-input-custom" placeholder="Calculado pelos dias úteis do período" value={metaHoras} /></Col>
            </Row>
            <h4 className="h6 mt-4">Supervisor da empresa</h4>
            <div className="mb-3"><label className="form-label-custom" htmlFor="supervisor-vaga">Supervisor cadastrado</label>
              <select id="supervisor-vaga" className="form-input-custom" required value={selecionado} onChange={e => setSupervisorId(e.target.value)}>
                <option value="">{supervisores.carregando ? 'Carregando supervisores…' : 'Selecione'}</option>
                {supervisoresCadastrados.map(item => <option key={item.id} value={item.id}>{item.nome} — {item.cargo}</option>)}
                <option value="novo">Cadastrar outro supervisor</option>
              </select>
            </div>
            {cadastrarSupervisor && <Row className="g-3 mb-4">{[
              ['nome', 'Nome'], ['cargo', 'Cargo'], ['formacao', 'Formação'], ['telefone', 'Telefone', 'tel'], ['email', 'E-mail', 'email'],
            ].map(([campo, rotulo, tipo]) => <Col xs={12} md={6} key={campo}>
              <label className="form-label-custom" htmlFor={`supervisor-${campo}-vaga`}>{rotulo}</label>
              <input id={`supervisor-${campo}-vaga`} type={tipo || 'text'} required maxLength={campo === 'email' ? 255 : campo === 'telefone' ? 15 : 120}
                placeholder={{ nome: 'Ex.: Maria Silva', cargo: 'Ex.: Analista', formacao: 'Ex.: Administração', telefone: '(33) 99999-9999', email: 'supervisor@empresa.com.br' }[campo]}
                inputMode={campo === 'telefone' ? 'tel' : undefined}
                className="form-input-custom" value={supervisor[campo]} onChange={e => setSupervisor(atual => ({ ...atual, [campo]: campo === 'telefone' ? mascararTelefone(e.target.value) : e.target.value }))} />
            </Col>)}</Row>}

            <h3 className="secao-titulo">Descrição das Atividades</h3>
            <div className="mb-3">
              <label className="form-label-custom" htmlFor="atividades-principais-vaga">Atividades principais a serem desenvolvidas</label>
              <textarea id="atividades-principais-vaga" required maxLength={2000} className="form-input-custom" rows={3}
                placeholder="Ex.: apoiar o desenvolvimento de sistemas e documentar as atividades" value={atividadesPrincipais}
                onChange={(e) => setAtividadesPrincipais(e.target.value)} />
            </div>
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

            <h3 className="secao-titulo">Seguro contra acidentes pessoais</h3>
            <Row className="g-3 mb-4">
              <Col xs={12} md={6}>
                <label className="form-label-custom" htmlFor="apolice-vaga">Número da apólice</label>
                <input id="apolice-vaga" required maxLength={255} className="form-input-custom" placeholder="Ex.: AP-123456"
                  value={numeroApolice} onChange={(e) => setNumeroApolice(e.target.value)} />
              </Col>
              <Col xs={12} md={6}>
                <label className="form-label-custom" htmlFor="seguradora-vaga">Seguradora</label>
                <input id="seguradora-vaga" required maxLength={255} className="form-input-custom" placeholder="Nome da seguradora"
                  value={nomeSeguradora} onChange={(e) => setNomeSeguradora(e.target.value)} />
              </Col>
            </Row>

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
                  maxLength={160}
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
          <button type="submit" form="form-vaga-empresa" className="btn-modal-publicar" disabled={salvando || supervisores.carregando || Boolean(supervisores.erro) || (!vaga && !cursos.dados?.length)}>
            {salvando ? 'Salvando…' : vaga ? 'Salvar alterações' : 'Salvar rascunho'}
          </button>
        </div>
      </div>
    </div>
  );
}

export default ModalNovaVaga;
