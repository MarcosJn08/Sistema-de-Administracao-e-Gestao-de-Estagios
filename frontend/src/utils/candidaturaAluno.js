import { consolidarHabilidades } from '../data/habilidades.js';
import api from '../services/api.js';

const chavePerfil = (usuarioId) => `sage:usuario:${usuarioId}:perfil`;
const chaveRascunho = (usuarioId, vagaId) => `sage:usuario:${usuarioId}:carta:${vagaId}`;
export const eventoPerfilAluno = 'sage:perfil-aluno-atualizado';

const texto = (valor) => typeof valor === 'string' ? valor.trim() : '';
const fotoValida = (valor) => typeof valor === 'string' && valor.length <= 700000
  && /^data:image\/(png|jpeg|webp);base64,[A-Za-z0-9+/=]+$/.test(valor);

function dadosPessoais(perfil) {
  return {
    foto: fotoValida(perfil?.foto) ? perfil.foto : '',
    telefone: texto(perfil?.telefone),
    endereco: texto(perfil?.endereco),
    cep: texto(perfil?.cep),
    resumo: texto(perfil?.resumo),
  };
}

function lerJson(chave) {
  try {
    return JSON.parse(localStorage.getItem(chave));
  } catch {
    return null;
  }
}

export function carregarPerfilAluno(usuarioId) {
  const salvo = usuarioId ? lerJson(chavePerfil(usuarioId)) : null;
  return combinarPerfilAluno(null, salvo);
}

export function combinarPerfilAluno(dados, local) {
  // O perfil deste navegador só preenche os campos antigos até o primeiro salvamento na conta.
  const perfil = dados?.perfil ?? local;
  return {
    nome: dados?.nome,
    formacao: dados?.formacao ?? {},
    pendenteSincronizacao: Boolean(dados && !dados.perfil && (local?.foto || local?.telefone)),
    ...dadosPessoais(perfil),
    habilidades: Array.isArray(perfil?.habilidades) ? perfil.habilidades.filter((item) => typeof item === 'string') : [],
    experiencia: texto(perfil?.experiencia),
    anexos: Array.isArray(local?.anexos) ? local.anexos.filter((item) => item && typeof item.id === 'string' && typeof item.nome === 'string') : [],
  };
}

export async function salvarPerfilAluno(usuarioId, perfil) {
  if (!usuarioId) throw new Error('Entre na sua conta para salvar o perfil.');
  const pessoais = dadosPessoais(perfil);
  if (pessoais.telefone && (!/^\+?[\d\s().-]{8,25}$/.test(pessoais.telefone)
    || !/^\d{10,15}$/.test(pessoais.telefone.replace(/\D/g, '')))) throw new Error('Informe um telefone válido, com DDD.');
  if (pessoais.cep && !/^\d{5}-?\d{3}$/.test(pessoais.cep)) throw new Error('Informe um CEP válido com 8 dígitos.');
  if (pessoais.endereco.length > 300 || pessoais.resumo.length > 1000) throw new Error('O endereço deve ter até 300 caracteres e o resumo até 1.000.');
  if (perfil.foto && !fotoValida(perfil.foto)) throw new Error('A foto de perfil não é válida. Escolha outra imagem.');
  const habilidades = consolidarHabilidades(perfil.habilidades);
  if (habilidades.length > 30 || habilidades.some((habilidade) => Array.from(habilidade).length > 160)) {
    throw new Error('Informe até 30 habilidades de até 160 caracteres cada.');
  }
  const { data } = await api.patch('/aluno/perfil', { ...pessoais, habilidades, experiencia: texto(perfil.experiencia) });
  const local = { anexos: perfil.anexos ?? [] };
  localStorage.setItem(chavePerfil(usuarioId), JSON.stringify(local));
  window.dispatchEvent(new Event(eventoPerfilAluno));
  return combinarPerfilAluno(data.data, local);
}

export function carregarRascunho(usuarioId, vagaId) {
  try {
    return sessionStorage.getItem(chaveRascunho(usuarioId, vagaId)) || '';
  } catch {
    return '';
  }
}

export function salvarRascunho(usuarioId, vagaId, carta) {
  const chave = chaveRascunho(usuarioId, vagaId);
  if (carta) sessionStorage.setItem(chave, carta);
  else sessionStorage.removeItem(chave);
}

export function apresentarStatusCandidatura(status) {
  const normalizado = String(status || '').toLowerCase().trim();
  if (['aprovado', 'aprovada'].includes(normalizado)) return { texto: 'Aprovada', variante: 'verde' };
  if (['reprovado', 'reprovada'].includes(normalizado)) return { texto: 'Reprovada', variante: 'vermelho' };
  if (['em análise', 'em analise'].includes(normalizado)) return { texto: 'Em análise', variante: 'ambar' };
  return { texto: status || 'Enviada', variante: 'cinza' };
}
