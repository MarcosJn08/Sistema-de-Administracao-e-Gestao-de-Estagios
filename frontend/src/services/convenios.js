import api from './api.js';
import { dataBr } from './vagas.js';

export const statusConvenio = {
  PENDENTE_ANALISE: { rotulo: 'Pendente de análise', variante: 'ambar' },
  AJUSTES_SOLICITADOS: { rotulo: 'Ajustes solicitados', variante: 'ambar' },
  ATIVO: { rotulo: 'Ativo', variante: 'verde' },
  EXPIRADO: { rotulo: 'Expirado', variante: 'vermelho' },
  REJEITADO: { rotulo: 'Rejeitado', variante: 'vermelho' },
};

export const nomesDocumentos = {
  solicitacao_assinada: 'Ficha cadastral ou convênio assinado',
  salubridade_assinada: 'Termo de salubridade assinado',
  anexo_direcao: 'Documento anexado pela Direção',
  solicitacao_direcao: 'Ficha cadastral ou convênio revisado pela Direção',
  salubridade_direcao: 'Termo de salubridade revisado pela Direção',
  contrato_social: 'Contrato social',
  certidao_receita: 'Certidão da Receita',
  registro_profissional: 'Documento profissional',
  comprovante_endereco: 'Comprovante de endereço',
  termo_renovacao: 'Termo de renovação',
};

export const nomesAcoes = {
  cadastro: 'Cadastro recebido',
  edicao: 'Número do processo atualizado',
  homologacao: 'Convênio homologado',
  devolucao: 'Devolvido para ajustes',
  rejeicao: 'Convênio rejeitado',
  reenvio: 'Proposta reenviada',
  renovacao: 'Convênio renovado',
  anexo_direcao: 'Documento anexado pela Direção',
};

export function apresentarConvenio(item) {
  const empresa = item.empresa;
  return {
    id: item.id,
    processo: item.numero_processo,
    status: statusConvenio[item.status]?.rotulo ?? item.status,
    variante: statusConvenio[item.status]?.variante,
    podeDecidir: item.status === 'PENDENTE_ANALISE',
    podeRenovar: Boolean(item.homologado_em) && ['ATIVO', 'EXPIRADO'].includes(item.status),
    inicio: dataBr(item.data_inicio),
    vencimento: dataBr(item.data_vencimento),
    submetidoEm: dataBr(item.submetido_em),
    documento: empresa.cnpj_cpf,
    razaoSocial: empresa.razao_social,
    tipo: ({ juridica: 'Pessoa jurídica', fisica: 'Pessoa física' })[empresa.tipo] ?? '—',
    representante: empresa.representante_legal || '—',
    email: empresa.email,
    telefone: empresa.telefone || '—',
    endereco: empresa.endereco || '—',
    area: empresa.ramo_atividade || '—',
    documentos: item.documentos ?? [],
    historico: item.historico ?? [],
  };
}

export async function obterAnexoConvenio(convenioId, documentoId, signal) {
  const { data } = await api.get(`/convenios/${convenioId}/documentos/${documentoId}/download`, { responseType: 'blob', signal });
  return data;
}

export async function anexarDocumentoDirecao(convenioId, tipo, arquivo) {
  const dados = new FormData();
  dados.append('tipo', tipo);
  dados.append('arquivo', arquivo);
  const { data } = await api.post(`/convenios/${convenioId}/documentos`, dados);
  return data;
}

export async function decidirConvenio(id, tipo, { observacoes, itens } = {}) {
  const operacoes = {
    aprovar: ['homologar'],
    reprovar: ['rejeitar', { parecer: observacoes }],
    devolver: ['devolver', { parecer: observacoes, ...(itens?.length ? { itens_pendencia: itens } : {}) }],
  };
  const [acao, dados] = operacoes[tipo];
  const { data } = await api.post(`/convenios/${id}/${acao}`, dados);
  return data;
}

export async function salvarConvenio(id, modo, dados) {
  if (modo === 'renovar') {
    const { data } = await api.post(`/convenios/${id}/renovar`, dados);
    return data;
  }
  const { data } = await api.put(`/convenios/${id}`, { numero_processo: dados.get('numero_processo').trim() || null });
  return data;
}
