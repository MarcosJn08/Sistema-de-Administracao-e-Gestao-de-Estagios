import { useState } from 'react';
import { useOutletContext } from 'react-router-dom';
import { Alert, Container } from 'react-bootstrap';
import { CircleAlert } from 'lucide-react';
import Header from '../components/Header.jsx';
import Footer from '../components/Footer.jsx';
import Button from '../components/Button/Button.jsx';
import ConvenioEmpresa from '../components/empresa/ConvenioEmpresa.jsx';
import './DashboardEmpresa.css';

const links = [['Resultado do convênio', '/sage/empresa/convenio-rejeitado']];

export default function ConvenioRejeitadoEmpresa() {
  const { cadastro, recarregarCadastro } = useOutletContext();
  const [novaTentativa, setNovaTentativa] = useState(false);

  return (
    <div className="dashboard-empresa-wrapper d-flex flex-column min-vh-100">
      <Header paginaAtiva="Resultado do convênio" customLinks={links} />
      <main className="flex-grow-1 py-4 py-md-5">
        <Container>
          <h1 className="dashboard-empresa-title d-flex align-items-center gap-2">
            <CircleAlert size={26} aria-hidden="true" /> Proposta de convênio reprovada
          </h1>
          <Alert variant="danger" className="my-3">
            A Direção não aprovou sua proposta. Você pode conferir o motivo abaixo e fazer uma nova tentativa
            usando esta mesma conta. O painel de empresa permanece bloqueado até a aprovação.
          </Alert>
          {!novaTentativa && <Button tipo="botao-sage-verde" className="mb-3" onClick={() => setNovaTentativa(true)}>
            Iniciar nova tentativa
          </Button>}
          <ConvenioEmpresa cadastro={cadastro} aoReenviar={recarregarCadastro} liberarNovaTentativa={novaTentativa} />
        </Container>
      </main>
      <Footer />
    </div>
  );
}
