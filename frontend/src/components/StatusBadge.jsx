import React from 'react';
import '../App.css';
import './StatusBadge.css';

function StatusBadge({ status, aberto, variante, variant, children, className }) {
  if (className) return <span className={className}>{children ?? status}</span>;

  if (aberto !== undefined) {
    if (!aberto) return null;
    return <span className="sage-status">{children ?? 'Inscrições abertas'}</span>;
  }

  const obterClasseBadge = (textoStatus, varianteDefinida) => {
    const varEscolhida = varianteDefinida || variant;
    if (varEscolhida) {
      return `badge-status-${varEscolhida}`;
    }

    const textoNormalizado = (textoStatus || '').toLowerCase().trim();

    if (
      (textoNormalizado.includes('deferido') && !textoNormalizado.includes('indeferido')) ||
      textoNormalizado.includes('aprovado') ||
      textoNormalizado === 'ativo' ||
      textoNormalizado === 'em estágio ativo' ||
      textoNormalizado === 'concluído'
    ) {
      return 'badge-status-verde';
    }
    if (textoNormalizado.includes('andamento')) {
      return 'badge-status-azul';
    }

    if (
      textoNormalizado.includes('analise') ||
      textoNormalizado.includes('análise') ||
      textoNormalizado === 'aguardando homologação' ||
      textoNormalizado.includes('pendente de aprovação') ||
      textoNormalizado === 'afastado' ||
      textoNormalizado === 'pendente'
    ) {
      return 'badge-status-ambar';
    }

    if (textoNormalizado.includes('revisão') || textoNormalizado.includes('revisao')) {
      return 'badge-status-azul';
    }

    if (
      textoNormalizado.includes('indeferido') ||
      textoNormalizado === 'rejeitado' ||
      textoNormalizado === 'rejeitada' ||
      textoNormalizado.includes('reprovado') ||
      textoNormalizado.includes('cancelado') ||
      textoNormalizado.includes('requer ajuste') ||
      textoNormalizado.includes('devolvido para correção') ||
      textoNormalizado.includes('devolvida para correção') ||
      textoNormalizado.includes('correção solicitada') ||
      textoNormalizado.includes('ajustes solicitados')
    ) {
      return 'badge-status-vermelho';
    }

    return 'badge-status-cinza';
  };

  const textoFinal = children ?? status;
  const classeBadge = obterClasseBadge(typeof textoFinal === 'string' ? textoFinal : status, variante);

  return (
    <span className={`badge-status ${classeBadge}`}>
      {textoFinal}
    </span>
  );
}

export default StatusBadge;
