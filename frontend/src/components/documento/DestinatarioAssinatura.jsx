export default function DestinatarioAssinatura({ assinatura, className = 'small text-muted' }) {
  const nome = assinatura?.destinatario_nome || assinatura?.usuario_nome;
  const previsto = Boolean(assinatura?.destinatario_previsto);
  return <div className={className}>
    {previsto ? 'Destinatário previsto' : 'Destinatário'}: {nome || (previsto ? 'Não definido' : 'Não identificado')}
  </div>;
}
