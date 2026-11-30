import { createContext, useContext } from 'react';

export const AuthContext = createContext(null);

const dashboards = {
  aluno: '/sage/aluno',
  professor: '/sage/professor',
  diretor: '/sage/diretor',
  empresa: '/sage/empresa',
};

export function getDashboardPath(role) {
  return dashboards[role] || '/sage/login';
}

export function isDocumentResubmissionPath(path) {
  return typeof path === 'string' && /^\/sage\/documentos\/\d+\/reenvio$/.test(path);
}

export function getPostLoginPath(role, requestedPath) {
  const dashboard = dashboards[role];
  if (!dashboard) return '/sage/login';
  if (isDocumentResubmissionPath(requestedPath)) return requestedPath;
  if (role === 'aluno' || typeof requestedPath !== 'string') return dashboard;

  const pathname = requestedPath.split(/[?#]/)[0];
  const ownArea = pathname === dashboard || pathname.startsWith(`${dashboard}/`);
  return ownArea ? requestedPath : dashboard;
}

export default function useAuth() {
  const context = useContext(AuthContext);
  if (!context) throw new Error('useAuth deve ser usado dentro de AuthProvider.');
  return context;
}
