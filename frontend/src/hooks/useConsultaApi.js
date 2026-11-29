import { useCallback, useEffect, useState } from 'react';
import api from '../services/api.js';

export default function useConsultaApi(path, { publica = false, espera = 0, escopo = null } = {}) {
  const [versao, setVersao] = useState(0);
  const [resultado, setResultado] = useState(null);
  const atual = path && resultado?.path === path && resultado?.versao === versao && resultado?.escopo === escopo ? resultado : null;
  const recarregar = useCallback(() => setVersao((v) => v + 1), []);

  useEffect(() => {
    if (!path) return;
    const controller = new AbortController();
    const timer = window.setTimeout(() => {
      api.get(path, { signal: controller.signal, skipAuth: publica, notifyUnauthorized: !publica })
        .then(({ data }) => {
          if (!controller.signal.aborted) setResultado({ path, versao, escopo, dados: data.data });
        })
        .catch((erro) => {
          if (!controller.signal.aborted) setResultado({ path, versao, escopo, erro });
        });
    }, espera);
    return () => {
      window.clearTimeout(timer);
      controller.abort();
    };
  }, [path, versao, publica, espera, escopo]);

  return {
    dados: atual?.dados,
    erro: atual?.erro,
    carregando: Boolean(path && !atual),
    recarregar,
  };
}
