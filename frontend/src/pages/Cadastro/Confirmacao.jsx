import "./Confirmacao.css";
import Button from "../../components/Button/Button.jsx";
import InfoLinha from "../../components/cadastro/InfoLinha.jsx";
import Footer from "../../components/Footer.jsx";
import { Navigate, useLocation } from 'react-router-dom';

function Confirmacao() {
  const { state: envio } = useLocation();
  if (!envio?.pedido || !envio.enviadoEm) return <Navigate to="/sage/cadastro/empresa" replace />;

  return (
    <div className="confirmacao-page">
      <main className="confirmacao-content">
        <section className="sucesso-card">
          <h2>Enviado com Sucesso!</h2>

          <p className="texto-sucesso">
            Seu convênio está em análise. Você receberá um e-mail
            quando houver atualizações sobre o status do cadastro.
          </p>

          <div className="linha"></div>

          <InfoLinha rotulo="Número do pedido" valor={envio.pedido} />
          <InfoLinha rotulo="Data de envio" valor={new Date(envio.enviadoEm).toLocaleDateString('pt-BR')} />
          <InfoLinha rotulo="Status" valor="Em análise" />

          <div className="aviso">
            <i className="bi bi-info-circle-fill"></i>
            <span>
              Você receberá um e-mail quando houver atualizações.
              O processo pode levar até 5 dias úteis. Você também pode acompanhar o convênio fazendo login na sua conta.
            </span>
          </div>
        </section>

        <div className="area-login">
          <Button texto="Conferir situação do convênio" tipo="botao-com-fundo" href="/sage/empresa/convenio">
            <i className="bi bi-chevron-right"></i>
          </Button>
        </div>
      </main>
      <Footer />
    </div>
  );
}

export default Confirmacao;
