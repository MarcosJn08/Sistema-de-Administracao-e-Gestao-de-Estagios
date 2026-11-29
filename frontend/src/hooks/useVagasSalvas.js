import { useEffect, useState } from 'react';
import { eventoVagasSalvas, listarVagasSalvas } from '../utils/vagasSalvasAluno.js';
import useAuth from './useAuth.js';

export default function useVagasSalvas() {
  const { user } = useAuth();
  const [, setVersao] = useState(0);
  useEffect(() => {
    const atualizar = () => setVersao((atual) => atual + 1);
    window.addEventListener('storage', atualizar);
    window.addEventListener(eventoVagasSalvas, atualizar);
    return () => {
      window.removeEventListener('storage', atualizar);
      window.removeEventListener(eventoVagasSalvas, atualizar);
    };
  }, []);
  return listarVagasSalvas(user?.id);
}
