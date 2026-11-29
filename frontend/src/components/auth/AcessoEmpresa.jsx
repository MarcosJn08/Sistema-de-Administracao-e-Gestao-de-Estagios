import { Navigate, Outlet, useLocation } from 'react-router-dom';
import useAuth from '../../hooks/useAuth.js';
import useConsultaApi from '../../hooks/useConsultaApi.js';

const acompanhamento = '/sage/empresa/convenio';
const rejeitado = '/sage/empresa/convenio-rejeitado';

export default function AcessoEmpresa() {
  const { user } = useAuth();
  const { pathname } = useLocation();
  const consulta = useConsultaApi('/empresas/me', { escopo: user?.id });

  if (consulta.carregando) return <main className="container py-5 text-center">
    <p role="status">Verificando a situação do convênio…</p>
  </main>;
  if (consulta.erro && consulta.erro.status !== 404) return <main className="container py-5 text-center">
    <p role="alert">Não foi possível verificar a situação do convênio.</p>
    <button type="button" className="btn btn-outline-success" onClick={consulta.recarregar}>Tentar novamente</button>
  </main>;

  const cadastro = consulta.dados;
  const status = cadastro?.convenio?.status;
  const caminho = pathname.replace(/\/+$/, '').toLowerCase();
  if (status === 'REJEITADO' && caminho !== rejeitado) return <Navigate to={rejeitado} replace />;
  if (status !== 'REJEITADO' && status !== 'ATIVO' && caminho !== acompanhamento) {
    return <Navigate to={acompanhamento} replace />;
  }
  if (status === 'ATIVO' && caminho === rejeitado) return <Navigate to={acompanhamento} replace />;

  return <Outlet context={{ cadastro, recarregarCadastro: consulta.recarregar }} />;
}
