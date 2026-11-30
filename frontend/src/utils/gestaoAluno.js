import api from '../services/api.js';

export const assinaturaPartes = { empresa: 'Empresa', aluno: 'Aluno', direcao: 'Direção' };

export const situacoesEstagio = {
  RASCUNHO: 'Rascunho',
  EM_ANALISE: 'Em análise',
  EM_ANDAMENTO: 'Em estágio ativo',
  CONCLUIDO: 'Concluído',
  ENCERRADO: 'Encerrado',
  CANCELADO_DESVIO_FUNCAO: 'Cancelado por desvio de função',
};

export async function finalizarEstagio(estagioId, acao) {
  const campo = acao.tipo === 'cancelar-desvio-funcao' ? 'justificativa_pedagogica' : 'motivo';
  try {
    const { data } = await api.post('/estagios/' + estagioId + '/' + acao.tipo, {
      [campo]: String(acao[campo] ?? '').trim(),
    });
    return data.data;
  } catch (error) {
    throw new Error(error.errors?.[campo]?.[0] || error.errors?.status?.[0] || error.message, { cause: error });
  }
}

export function exigeHomologacaoFinal(documento) {
  return ['tce', 'ficha-matricula'].includes(documento.tipo);
}

export function podeHomologarHoras(aluno) {
  return Boolean(aluno.estagio && aluno.situacao !== 'Encerrado' && !aluno.progresso.homologadoEm
    && aluno.progresso.metaHoras > 0 && aluno.progresso.horasConcluidas >= aluno.progresso.metaHoras);
}

export function pendenciasAssinaturas(documento) {
  if (Array.isArray(documento.pendenciasAssinaturas)) {
    return documento.pendenciasAssinaturas;
  }
  const tipoNorm = String(documento.tipo || '').toLowerCase();
  const partes = (tipoNorm === 'tce') ? ['empresa', 'aluno', 'ifnmg'] : ['aluno', 'ifnmg'];
  return partes.filter((parte) => {
    const assinaturas = documento.assinaturas || {};
    const status = assinaturas[parte]?.status || assinaturas[parte];
    return status !== 'assinado';
  });
}

export async function buscarStatusAssinaturas(documentoId) {
  try {
    const { data } = await api.get(`/documentos/${documentoId}/assinaturas`);
    return data.data || data;
  } catch (error) {
    throw new Error(error.response?.data?.message || error.message || 'Erro ao consultar assinaturas.');
  }
}

export async function assinarDocumentoDigitalmente(documentoId) {
  try {
    const { data } = await api.post(`/documentos/${documentoId}/assinar`);
    return data.data || data;
  } catch (error) {
    throw new Error(error.response?.data?.message || error.message || 'Erro ao assinar documento.');
  }
}

export async function iniciarAssinaturaDocuSign(documentoId, returnUrl = window.location.href) {
  try {
    const { data } = await api.post(`/documentos/${documentoId}/docusign/sessao`, {
      return_url: returnUrl,
    });
    return data.data || data;
  } catch (error) {
    const backendMsg = error.response?.data?.errors
      ? Object.values(error.response.data.errors).flat().join(' ')
      : error.response?.data?.message;
    throw new Error(backendMsg || error.message || 'Erro ao iniciar sessão no DocuSign.');
  }
}

export function podeAvaliarDocumentoAluno(documento, perfil) {
  if (perfil === 'diretor') return true;
  if (perfil !== 'professor') return false;
  return !exigeHomologacaoFinal(documento) || !(documento.aprovadoPelaDirecao
    || (['Aprovado', 'Deferido'].includes(documento.status) && documento.assinaturas?.direcao === 'assinado'));
}

export function aplicarAcaoAluno(aluno, acao, { perfil, alunos = [] } = {}) {
  if (perfil !== 'diretor' && !(perfil === 'professor' && ['aprovar', 'devolver'].includes(acao.tipo))) {
    throw new Error('Esta ação é exclusiva da Direção.');
  }
  const agora = new Date().toISOString();
  const motivo = String(acao.motivo || '').trim();
  const estagioEditavel = aluno.estagio && !['Encerrado', 'Concluído'].includes(aluno.situacao);

  switch (acao.tipo) {
    case 'cadastro': {
      const campos = Object.fromEntries(['nome', 'matricula', 'email', 'cpf', 'telefone'].map((campo) => [campo, String(acao[campo] || '').trim()]));
      if (!campos.nome || !campos.matricula || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(campos.email)) {
        throw new Error('Preencha nome, matrícula e um e-mail válido.');
      }
      if (alunos.some((outro) => outro.id !== aluno.id && outro.matricula === campos.matricula)) {
        throw new Error('Esta matrícula já pertence a outro aluno.');
      }
      return { ...aluno, ...campos };
    }
    case 'horas': {
      if (aluno.modalidade !== 'Ensino Médio Integrado') throw new Error('Esta validação está disponível para o Ensino Médio Integrado.');
      if (!estagioEditavel || aluno.progresso.homologadoEm) throw new Error('A carga horária não está disponível para alteração.');
      const horas = Number(acao.horas);
      if (String(acao.horas).trim() === '' || !Number.isFinite(horas) || horas < 0 || horas > 40) throw new Error('O total de projetos deve estar entre 0 e 40 horas.');
      if (!motivo) throw new Error('Informe o projeto e a justificativa da validação.');
      return { ...aluno, progresso: { ...aluno.progresso, horasProjeto: horas,
        horasConcluidas: aluno.progresso.horasEstagio + horas, justificativaProjetos: motivo, projetosValidadosEm: agora } };
    }
    case 'homologar':
      if (!podeHomologarHoras(aluno)) throw new Error('É necessário atingir a carga horária obrigatória para homologar.');
      return { ...aluno, situacao: 'Concluído', progresso: { ...aluno.progresso, homologadoEm: agora } };
    case 'aprovar':
    case 'devolver': {
      const documento = aluno.documentos.find((item) => item.id === acao.documentoId);
      if (!documento) throw new Error('Documento não encontrado.');
      if (!podeAvaliarDocumentoAluno(documento, perfil)) throw new Error('Este documento já foi homologado pela Direção.');
      if (acao.tipo === 'devolver' && !motivo) throw new Error('Informe a justificativa da devolução.');
      if (perfil === 'diretor' && acao.tipo === 'aprovar' && exigeHomologacaoFinal(documento) && pendenciasAssinaturas(documento).length) {
        throw new Error('Aguarde as assinaturas do aluno e, no TCE, da empresa para aprovar.');
      }
      if (perfil === 'professor') {
        const aprovado = acao.tipo === 'aprovar';
        return { ...aluno, documentos: aluno.documentos.map((item) => item.id === documento.id
          ? { ...item, status: aprovado ? (exigeHomologacaoFinal(item) ? 'Em análise' : 'Aprovado') : 'Requer ajuste',
            parecerProfessor: aprovado ? 'Aprovado' : 'Requer ajuste',
            justificativa: aprovado ? '' : motivo, analisadoPeloProfessorEm: agora }
          : item) };
      }
      return { ...aluno, documentos: aluno.documentos.map((item) => item.id === documento.id
        ? { ...item, status: acao.tipo === 'aprovar' ? 'Aprovado' : 'Requer ajuste',
          aprovadoPelaDirecao: acao.tipo === 'aprovar', justificativa: acao.tipo === 'devolver' ? motivo : '', analisadoEm: agora }
        : item) };
    }
    default: throw new Error('Ação inválida.');
  }
}

export function baixarPreviaCertidao(aluno) {
  const texto = `SAGE — PRÉVIA DA CERTIDÃO DE CARGA HORÁRIA\nSem validade oficial ou assinatura digital.\n\nAluno: ${aluno.nome}\nMatrícula: ${aluno.matricula}\nCurso: ${aluno.curso}\nEmpresa: ${aluno.estagio?.empresa || 'Não informada'}\n\nCarga horária cumprida: ${aluno.progresso.horasConcluidas}h\nHoras de estágio: ${aluno.progresso.horasEstagio}h\nAproveitamento de projetos: ${aluno.progresso.horasProjeto}h\nCarga horária obrigatória: ${aluno.progresso.metaHoras}h\n\nPrévia gerada em: ${new Date().toLocaleDateString('pt-BR')}\nA emissão oficial depende da homologação e assinatura no sistema institucional.`;
  const url = URL.createObjectURL(new Blob([texto], { type: 'text/plain;charset=utf-8' }));
  const link = document.createElement('a');
  link.href = url;
  link.download = `previa-certidao-aluno-${aluno.id}.txt`;
  link.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}
