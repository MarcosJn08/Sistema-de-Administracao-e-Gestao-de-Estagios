import { Container } from 'react-bootstrap';
import { ArrowLeft, Handshake } from 'lucide-react';
import { useOutletContext } from 'react-router-dom';
import Header from '../components/Header.jsx';
import Footer from '../components/Footer.jsx';
import Button from '../components/Button/Button.jsx';
import ConvenioEmpresa from '../components/empresa/ConvenioEmpresa.jsx';
import './DashboardEmpresa.css';

export default function SituacaoConvenioEmpresa() {
  const { cadastro, recarregarCadastro } = useOutletContext();
  const vigente = cadastro?.convenio?.status === 'ATIVO';
  return (
    <div className="dashboard-empresa-wrapper d-flex flex-column min-vh-100">
      <Header paginaAtiva="Meu convênio" customLinks={vigente ? undefined : [['Meu convênio', '/sage/empresa/convenio']]} />
      <main className="flex-grow-1 py-4 py-md-5">
        <Container>
          <div className="dashboard-empresa-header align-items-start">
            <div>
              <h1 className="dashboard-empresa-title d-flex align-items-center gap-2">
                <Handshake size={26} aria-hidden="true" /> Situação do convênio
              </h1>
              <p className="dashboard-empresa-subtitle">Acompanhe sua proposta, confira o parecer da Direção e envie correções quando solicitado.</p>
            </div>
            {vigente && <Button tipo="botao-acao-contorno" href="/sage/empresa" className="gap-2">
              <ArrowLeft size={16} aria-hidden="true" /> Voltar à gestão de vagas
            </Button>}
          </div>
          <ConvenioEmpresa cadastro={cadastro} aoReenviar={recarregarCadastro} />
        </Container>
      </main>
      <Footer />
    </div>
  );
}
