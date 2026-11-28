import { useEffect, useState } from 'react';
import { carregarPerfilAluno, combinarPerfilAluno, eventoPerfilAluno } from '../utils/candidaturaAluno.js';
import useAuth from './useAuth.js';
import useConsultaApi from './useConsultaApi.js';

export default function usePerfilAluno({ sincronizar = true, ativo = true } = {}) {
  const { user } = useAuth();
  const usuarioId = user?.id;
  const consultar = Boolean(ativo && user?.role === 'aluno');
  const { dados, carregando, erro, recarregar } = useConsultaApi(consultar ? '/aluno/perfil' : null, { escopo: usuarioId });
  const [perfil, setPerfil] = useState(() => ({ usuarioId, dados: carregarPerfilAluno(usuarioId) }));
  useEffect(() => {
    if (!consultar || !sincronizar) return;
    const atualizar = () => {
      setPerfil({ usuarioId, dados: carregarPerfilAluno(usuarioId) });
      recarregar();
    };
    window.addEventListener('storage', atualizar);
    window.addEventListener(eventoPerfilAluno, atualizar);
    return () => {
      window.removeEventListener('storage', atualizar);
      window.removeEventListener(eventoPerfilAluno, atualizar);
    };
  }, [consultar, sincronizar, usuarioId, recarregar]);
  const local = perfil.usuarioId === usuarioId ? perfil.dados : carregarPerfilAluno(usuarioId);
  return { ...combinarPerfilAluno(dados, local), carregando, erro, recarregar };
}
