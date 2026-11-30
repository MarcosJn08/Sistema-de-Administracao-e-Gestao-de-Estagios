import api from './api.js';
import { formatarBolsa, formatarData } from '../utils/formatters.js';

export const modalidades = { presencial: 'Presencial', remoto: 'Remoto', hibrido: 'Híbrido' };
export const tiposEstagio = { obrigatorio: 'Estágio obrigatório', nao_obrigatorio: 'Estágio não obrigatório' };
export const statusVaga = { rascunho: 'Rascunho', ativa: 'Ativa', pausada: 'Pausada', encerrada: 'Encerrada' };
export const statusCandidato = { em_analise: 'Em Análise', aprovado: 'Aprovado', reprovado: 'Reprovado', retirada: 'Retirada' };

export function comFiltros(path, filtros) {
  const params = new URLSearchParams(Object.entries(filtros).filter(([, valor]) => valor != null && valor !== ''));
  return params.size ? `${path}?${params}` : path;
}

export function mensagemApi(erro) {
  return Object.values(erro?.errors || {}).flat().join(' ') || erro?.message || 'Não foi possível concluir a operação.';
}

export const dataBr = (valor) => valor ? formatarData(valor.slice(0, 10)) : '—';

// O contrato da API não depende dos nomes e rótulos usados pelos componentes.
export function apresentarVaga(vaga) {
  const bolsa = vaga.bolsa == null ? null : Number(vaga.bolsa);
  return {
    ...vaga,
    cidade: vaga.localizacao,
    modalidade: modalidades[vaga.modalidade],
    tipo: tiposEstagio[vaga.tipo_estagio],
    carga_horaria: `${vaga.carga_horaria_semanal}h semanais`,
    valor_bolsa: bolsa,
    bolsa_auxilio: formatarBolsa(bolsa, 'Não informada'),
    vagas_disponiveis: vaga.vagas_disponiveis ?? vaga.quantidade,
    competencias: vaga.requisitos,
    status: statusVaga[vaga.status],
  };
}

export function apresentarCandidatura(item) {
  return {
    id: item.id,
    vagaId: String(item.vaga.id),
    vaga: item.vaga.titulo,
    empresa: item.vaga.empresa,
    curso: item.vaga.curso,
    publicada: item.vaga.publicada,
    status: statusCandidato[item.status],
    cartaApresentacao: item.carta_apresentacao,
    formacao: item.formacao,
    dataInscricao: item.data_candidatura,
    habilidades: item.habilidades ?? [],
    resumo: item.resumo,
    experiencia: item.experiencia,
    curriculo: item.curriculo,
    anexos: item.anexos ?? [],
  };
}

export function apresentarCandidato(candidato) {
  return {
    ...candidato,
    status: statusCandidato[candidato.status],
    dataInscricao: dataBr(candidato.data_candidatura),
    cartaApresentacao: candidato.carta_apresentacao,
    vagaSolicitada: candidato.vaga?.titulo,
  };
}

export async function enviarCandidatura(id, carta, curriculo, perfil, arquivos) {
  const corpo = new FormData();
  corpo.append('carta_apresentacao', carta.trim());
  if (curriculo) corpo.append('curriculo', curriculo);
  if (perfil.resumo) corpo.append('resumo', perfil.resumo);
  if (perfil.experiencia) corpo.append('experiencia', perfil.experiencia);
  perfil.habilidades.forEach((habilidade) => corpo.append('habilidades[]', habilidade));
  arquivos.forEach(({ arquivo, nome }) => corpo.append('anexos[]', arquivo, nome));
  const { data } = await api.post(`/vagas/${id}/candidatar`, corpo);
  return apresentarCandidatura(data.data);
}

export async function salvarTriagem(id, status) {
  const { data } = await api.patch(`/empresa/candidaturas/${id}/status`, { status });
  return apresentarCandidato(data.data);
}

export function arquivosDaCandidatura(candidatura) {
  return [...(candidatura.curriculo ? [candidatura.curriculo] : []), ...(candidatura.anexos ?? [])];
}

export async function baixarAnexoCandidatura(anexo) {
  if (!anexo.url?.startsWith('/api/')) throw new Error('Arquivo não disponível.');
  let dados;
  try {
    ({ data: dados } = await api.get(anexo.url.slice(4), { responseType: 'blob' }));
  } catch (erro) {
    if (erro.status === 404) throw new Error('Arquivo não disponível.', { cause: erro });
    throw erro;
  }
  const url = URL.createObjectURL(dados);
  const link = document.createElement('a');
  link.href = url;
  link.download = anexo.nome;
  link.click();
  window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}
