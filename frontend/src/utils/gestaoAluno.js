import api from '../services/api.js';

export const assinaturaPartes = { empresa: 'Empresa', aluno: 'Aluno', direcao: 'Direção' };

export const situacoesEstagio = {
  RASCUNHO: 'Em preparação',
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

export async function analisarAproveitamentoProjeto(id, { status, parecer, horas_homologadas }) {
  try {
    const { data } = await api.post(`/aproveitamento-projetos/${id}/analisar`, {
      status,
      parecer: parecer.trim(),
      ...(status === 'HOMOLOGADO' ? { horas_homologadas } : {}),
    });
    return data.data;
  } catch (error) {
    const mensagem = Object.values(error.errors ?? {}).flat()[0] || error.message;
    throw new Error(mensagem, { cause: error });
  }
}

export async function baixarAnexoProjeto(id, anexo) {
  const { data } = await api.get(`/aproveitamento-projetos/${id}/anexos/${anexo}`, { responseType: 'blob' });
  baixarArquivo(data, `${anexo}-projeto-${id}.pdf`);
}

export function exigeHomologacaoFinal(documento) {
  return ['tce', 'ficha-matricula'].includes(documento.tipo);
}

export async function homologarConclusao(estagioId) {
  try {
    const { data } = await api.patch(`/estagios/${estagioId}/status`, { status: 'CONCLUIDO' });
    return data.data;
  } catch (error) {
    throw new Error(error.errors?.status?.[0] || error.message, { cause: error });
  }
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
    throw new Error(error.response?.data?.message || error.message || 'Erro ao consultar assinaturas.', { cause: error });
  }
}

export async function assinarDocumentoDigitalmente(documentoId) {
  try {
    const { data } = await api.post(`/documentos/${documentoId}/assinar`);
    return data.data || data;
  } catch (error) {
    throw new Error(error.response?.data?.message || error.message || 'Erro ao assinar documento.', { cause: error });
  }
}

export async function iniciarAssinaturaDocuSign(documentoId, returnUrl = window.location.href) {
  try {
    const { data } = await api.post(`/documentos/${documentoId}/docusign/sessao`, {
      return_url: returnUrl,
    });
    return data.data || data;
  } catch (error) {
    const detalhes = error.errors ?? error.response?.data?.errors;
    const backendMsg = Object.values(detalhes || {}).flat().filter(Boolean).join(' ')
      || error.response?.data?.message;
    throw new Error(backendMsg || error.message || 'Erro ao iniciar sessão no DocuSign.', { cause: error });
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

export async function baixarCertidao(estagioId) {
  const { data } = await api.get(`/estagios/${estagioId}/gerar-certidao-pdf`, { responseType: 'blob' });
  baixarArquivo(data, `certidao-estagio-${estagioId}.pdf`);
}

function baixarArquivo(arquivo, nome) {
  const url = URL.createObjectURL(arquivo);
  const link = document.createElement('a');
  link.href = url;
  link.download = nome;
  link.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}
