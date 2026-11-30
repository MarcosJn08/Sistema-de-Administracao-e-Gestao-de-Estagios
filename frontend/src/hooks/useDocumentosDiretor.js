import { useEffect, useState } from 'react';
import api from '../services/api.js';

const situacoes = {
  PENDENTE: 'Pendente', EM_ANALISE: 'Em análise', DEFERIDO: 'Deferido',
  NECESSITA_AJUSTES: 'Correção solicitada', EXPIRADO: 'Expirado', REJEITADO: 'Rejeitado',
  AGUARDANDO_ORIENTADOR: 'Aguardando orientador',
};

export const rotuloSituacaoDocumento = (status) => situacoes[status] ?? status;

export default function useDocumentosDiretor({ ativo = true, alunoId } = {}) {
  const [consulta, setConsulta] = useState(null);
  const [versao, setVersao] = useState(0);

  useEffect(() => {
    if (!ativo) return;
    const controller = new AbortController();
    api.get('/diretor/documentos-estagio', { params: { aluno_id: alunoId }, signal: controller.signal })
      .then(({ data }) => {
        if (!controller.signal.aborted) setConsulta({ alunoId, versao, dados: data.data });
      })
      .catch((erro) => {
        if (controller.signal.aborted) return;
        setConsulta((anterior) => ({
          alunoId, versao, erro: erro.message,
          dados: anterior?.alunoId === alunoId ? anterior?.dados : null,
        }));
      });
    return () => controller.abort();
  }, [ativo, alunoId, versao]);

  const atual = consulta?.alunoId === alunoId ? consulta : null;
  const documentos = (atual?.dados || []).map((doc) => {
    const base = doc.estagio_id == null
      ? `/diretor/fichas-matricula/${doc.id}`
      : `/estagios/${doc.estagio_id}/documentos/${doc.id}`;
    return {
      ...doc, integrado: true, status: rotuloSituacaoDocumento(doc.status),
      estagioId: doc.estagio_id, podeAvaliar: doc.pode_analisar, temArquivo: doc.tem_arquivo,
      temArquivoDirecao: doc.tem_arquivo_direcao,
      descricao: doc.status === 'NECESSITA_AJUSTES' ? null : doc.observacoes,
      justificativa: doc.status === 'NECESSITA_AJUSTES' ? doc.observacoes : null,
      data: doc.created_at ? new Date(doc.created_at).toLocaleDateString('pt-BR') : '',
      download: doc.estagio_id == null ? `${base}/arquivo` : `${base}/download`,
      analise: doc.estagio_id == null ? base : `${base}/analise`,
      historico: doc.estagio_id == null ? null : `${base}/historico`,
    };
  });

  function recarregar() {
    setVersao((valor) => valor + 1);
  }

  async function avaliar(doc, { tipo, motivo, destinatario, prazo }) {
    const status = { aprovar: 'DEFERIDO', devolver: 'NECESSITA_AJUSTES', rejeitar: 'REJEITADO' }[tipo];
    const observacoes = motivo?.trim() || null;
    if (tipo !== 'aprovar' && (observacoes?.length ?? 0) < 10) {
      throw new Error('Informe uma justificativa com pelo menos 10 caracteres.');
    }

    const { data } = await api.patch(doc.analise, { status, observacoes, destinatario, prazo_reenvio: prazo });
    const atualizado = data.data;
    setConsulta((anterior) => anterior?.dados && anterior.alunoId === alunoId ? {
      ...anterior,
      dados: anterior.dados.map((item) => item.id === doc.id ? {
        ...item, status: atualizado.status, observacoes: atualizado.observacoes, pode_analisar: false,
      } : item),
    } : anterior);
    recarregar();
    return rotuloSituacaoDocumento(atualizado.status);
  }

  return { documentos, avaliar, recarregar, erro: atual?.erro, carregando: ativo && atual?.versao !== versao };
}
