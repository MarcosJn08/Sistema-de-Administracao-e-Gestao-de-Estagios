import { apresentarCandidatura, comFiltros, mensagemApi } from '../services/vagas.js';
import useConsultaApi from './useConsultaApi.js';
import useAuth from './useAuth.js';

export default function useCandidaturasAluno(filtros = {}, { ativa = true, espera = 0 } = {}) {
  const consulta = useConsultaApi(ativa ? comFiltros('/aluno/candidaturas', filtros) : null, { espera });
  return { ...consulta, candidaturas: consulta.dados?.items.map(apresentarCandidatura) ?? [] };
}

export function useInscricaoVaga(vaga) {
  const { role } = useAuth();
  const consulta = useCandidaturasAluno({ vaga_id: vaga?.id }, { ativa: Boolean(role === 'aluno' && vaga) });
  const curso = consulta.dados?.curso;
  let impedimento = '';
  if (vaga && role) {
    if (role !== 'aluno') impedimento = 'Somente alunos podem se candidatar.';
    else if (consulta.carregando) impedimento = 'Verificando o vínculo acadêmico…';
    else if (consulta.erro) impedimento = mensagemApi(consulta.erro);
    else if (!curso) impedimento = 'Sua conta não tem vínculo acadêmico. Procure o Núcleo de Estágio.';
    else if (curso.id !== vaga.curso_id) impedimento = 'Você só pode se candidatar a vagas do seu curso.';
    else impedimento = consulta.dados?.impedimento_matricula ?? '';
  }

  return { candidatura: consulta.candidaturas.find((item) => item.status !== 'Retirada'), curso, impedimento, recarregar: consulta.recarregar };
}
