import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import "./Dados.css";
import HeaderCadastro from "../../components/cadastro/HeaderCadastro.jsx";
import TituloCadastro from "../../components/cadastro/TituloCadastro.jsx";
import CardCadastro from "../../components/cadastro/CardCadastro.jsx";
import Input from "../../components/Input/Input.jsx";
import Select from "../../components/Select.jsx";
import Button from "../../components/Button/Button.jsx";
import Footer from "../../components/Footer.jsx";
import {
  cadastroEmpresaVazio,
  guardarCadastroEmpresa,
  mascararCep,
  mascararCnpj,
  mascararCpf,
  mascararTelefone,
  obterCadastroEmpresa,
  validarCadastroEmpresa,
} from '../../utils/cadastroEmpresa.js';

function Campo({ nome, erro, children, className = '' }) {
  return (
    <div className={`campo-cadastro ${className}`.trim()}>
      {children}
      {erro && <p id={`${nome}-erro`} className="campo-cadastro-erro" role="alert">{erro}</p>}
    </div>
  );
}

function Dados() {
  const navigate = useNavigate();
  const [dados, setDados] = useState(() => obterCadastroEmpresa() ?? cadastroEmpresaVazio);
  const [tocados, setTocados] = useState({});
  const [tentouEnviar, setTentouEnviar] = useState(false);
  const erros = validarCadastroEmpresa(dados);
  const erroVisivel = (campo) => (tentouEnviar || tocados[campo]) ? erros[campo] : '';
  const propriedadesCampo = (campo) => ({
    value: dados[campo],
    onSubmit: (evento) => { evento.preventDefault(); avancar(); },
    onBlur: () => setTocados((atuais) => ({ ...atuais, [campo]: true })),
    isInvalid: Boolean(erroVisivel(campo)),
    'aria-describedby': erroVisivel(campo) ? `${campo}-erro` : undefined,
    required: campo !== 'nomeEmpresa',
  });
  const atualizar = (campo, valor) => setDados((atuais) => ({ ...atuais, [campo]: valor }));
  const alterar = (campo, mascara) => (evento) => atualizar(campo, mascara ? mascara(evento.target.value) : evento.target.value);

  const avancar = () => {
    setTentouEnviar(true);
    if (Object.keys(erros).length > 0) {
      const primeiroCampo = Object.keys(erros)[0];
      requestAnimationFrame(() => document.getElementById(primeiroCampo)?.focus());
      return;
    }
    guardarCadastroEmpresa(dados);
    navigate('/sage/cadastro/documento');
  };

  return (
    <div className="dados-page">
      <HeaderCadastro passo01="passo-concluido" passo02="proximo-passo" />
      <main className="dados-content">
        <TituloCadastro icone="bi bi-buildings-fill" titulo="Cadastro de Empresa"
          subtitulo="Etapa 1 de 2 — preencha os dados da empresa e do supervisor" />

        <CardCadastro titulo="Dados da Empresa" subtitulo="Informações principais da empresa.">
          <Campo nome="tipo" className="campo-full">
            <Select id="tipo" titulo="Tipo de cadastro" value={dados.tipo}
              onChange={(evento) => setDados((atuais) => ({ ...atuais, tipo: evento.target.value, cnpj: '' }))}>
              <option value="juridica">Pessoa jurídica</option>
              <option value="fisica">Pessoa física</option>
            </Select>
          </Campo>
          <Campo nome="razaoSocial" erro={erroVisivel('razaoSocial')}>
            <Input id="razaoSocial" titulo={dados.tipo === 'fisica' ? 'Nome completo' : 'Razão social'} tipo="text"
              maxLength={120} autoComplete="organization" {...propriedadesCampo('razaoSocial')} onChange={alterar('razaoSocial')} />
          </Campo>
          {dados.tipo === 'juridica' && <Campo nome="nomeEmpresa">
            <Input id="nomeEmpresa" titulo="Nome fantasia (opcional)" tipo="text" placeholder="Ex.: Shelby"
              maxLength={100} {...propriedadesCampo('nomeEmpresa')} onChange={alterar('nomeEmpresa')} />
          </Campo>}
          <Campo nome="cnpj" erro={erroVisivel('cnpj')}>
            <Input id="cnpj" titulo={dados.tipo === 'fisica' ? 'CPF' : 'CNPJ'} tipo="text" inputMode={dados.tipo === 'fisica' ? 'numeric' : 'text'}
              maxLength={18} autoComplete="off" {...propriedadesCampo('cnpj')}
              onChange={alterar('cnpj', dados.tipo === 'fisica' ? mascararCpf : mascararCnpj)} />
          </Campo>
          {dados.tipo === 'juridica' && <>
            <Campo nome="representante" erro={erroVisivel('representante')}>
              <Input id="representante" titulo="Representante legal" maxLength={120}
                {...propriedadesCampo('representante')} onChange={alterar('representante')} />
            </Campo>
            <Campo nome="cpfRepresentante" erro={erroVisivel('cpfRepresentante')}>
              <Input id="cpfRepresentante" titulo="CPF do representante legal" inputMode="numeric" maxLength={14}
                {...propriedadesCampo('cpfRepresentante')} onChange={alterar('cpfRepresentante', mascararCpf)} />
            </Campo>
          </>}
          <Campo nome="ramoAtividade" erro={erroVisivel('ramoAtividade')}>
            <Input id="ramoAtividade" titulo="Ramo de atividade" tipo="text" placeholder="Ex.: Tecnologia da informação"
              maxLength={100} {...propriedadesCampo('ramoAtividade')} onChange={alterar('ramoAtividade')} />
          </Campo>
          <Campo nome="endereco" erro={erroVisivel('endereco')} className="campo-full">
            <Input id="endereco" titulo="Rua / Avenida / Praça" maxLength={255} autoComplete="street-address"
              {...propriedadesCampo('endereco')} onChange={alterar('endereco')} />
          </Campo>
          {['numero', 'bairro', ...(dados.tipo === 'juridica' ? ['complemento', 'cargoRepresentante'] : ['fax', 'habilitacao', 'conselho', 'registro', 'periodoOferta', 'limiteEstagiarios'])].map((campo) => (
            <Campo key={campo} nome={campo} erro={erroVisivel(campo)}>
              <Input id={campo} titulo={({ numero: 'Número', bairro: 'Bairro', complemento: 'Complemento', cargoRepresentante: 'Cargo do representante legal', fax: 'Fax (opcional)', habilitacao: 'Habilitação profissional', conselho: 'Conselho de classe', registro: 'Número do registro', periodoOferta: 'Período do ano em que oferece estágio', limiteEstagiarios: 'Número de estagiários (até 10)' })[campo]}
                tipo={campo === 'limiteEstagiarios' ? 'number' : 'text'} min={campo === 'limiteEstagiarios' ? 1 : undefined} max={campo === 'limiteEstagiarios' ? 10 : undefined}
                {...propriedadesCampo(campo)} required={campo !== 'fax' && campo !== 'complemento'} onChange={alterar(campo)} />
            </Campo>
          ))}
          <Campo nome="identidadeResponsavel" erro={erroVisivel('identidadeResponsavel')}>
            <Input id="identidadeResponsavel" titulo="Identidade do responsável legal" {...propriedadesCampo('identidadeResponsavel')} onChange={alterar('identidadeResponsavel')} />
          </Campo>
          {dados.tipo === 'fisica' && <div className="campo-cadastro campo-full">
            <label htmlFor="cursos">Cursos para os quais poderá oferecer estágio</label>
            {['Técnico em Informática', 'Tecnologia em Análise e Desenvolvimento de Sistemas', 'Técnico em Agropecuária', 'Bacharelado em Agronomia', 'Técnico em Zootecnia', 'Tecnologia em Processos Gerenciais', 'Técnico em Enfermagem', 'Técnico em Administração'].map((curso) => <label key={curso} className="d-block"><input type="checkbox" checked={dados.cursos?.includes(curso) || false} onChange={(evento) => atualizar('cursos', evento.target.checked ? [...(dados.cursos || []), curso] : dados.cursos.filter((item) => item !== curso))} /> {curso}</label>)}
            {erroVisivel('cursos') && <p className="campo-cadastro-erro" role="alert">{erroVisivel('cursos')}</p>}
            <p>Benefícios oferecidos ao estudante</p>
            {['remuneracao', 'alimentacao', 'hospedagem', 'transporte'].map((beneficio) => <label key={beneficio} className="d-inline-block me-3"><input type="checkbox" checked={Boolean(dados[beneficio])} onChange={(evento) => atualizar(beneficio, evento.target.checked)} /> {beneficio[0].toUpperCase() + beneficio.slice(1)}</label>)}
          </div>}
          <Campo nome="emailEmpresa" erro={erroVisivel('emailEmpresa')} className="campo-full">
            <Input id="emailEmpresa" titulo="E-mail institucional" tipo="email" placeholder="contato@empresa.com.br"
              maxLength={160} autoComplete="email" {...propriedadesCampo('emailEmpresa')} onChange={alterar('emailEmpresa')} />
          </Campo>
          <Campo nome="senha" erro={erroVisivel('senha')} className="campo-full">
            <Input id="senha" titulo="Senha" tipo="password" placeholder="Mínimo de 8 caracteres"
              maxLength={72} autoComplete="new-password" {...propriedadesCampo('senha')} onChange={alterar('senha')} />
            <p className="campo-cadastro-ajuda">Use letra maiúscula, letra minúscula e número.</p>
          </Campo>
          <Campo nome="cep" erro={erroVisivel('cep')}>
            <Input id="cep" titulo="CEP" tipo="text" placeholder="00000-000" inputMode="numeric"
              maxLength={9} autoComplete="postal-code" {...propriedadesCampo('cep')} onChange={alterar('cep', mascararCep)} />
          </Campo>
          <Campo nome="cidade" erro={erroVisivel('cidade')}>
            <Input id="cidade" titulo="Cidade" tipo="text" placeholder="Ex.: Almenara"
              maxLength={80} autoComplete="address-level2" {...propriedadesCampo('cidade')} onChange={alterar('cidade')} />
          </Campo>
          <Campo nome="uf" erro={erroVisivel('uf')}>
            <Select id="uf" titulo="UF" autoComplete="address-level1" {...propriedadesCampo('uf')} onChange={alterar('uf')}>
              <option value="">Selecione</option>
              {['AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'].map((uf) => <option key={uf} value={uf}>{uf}</option>)}
            </Select>
          </Campo>
          <Campo nome="telefone" erro={erroVisivel('telefone')}>
            <Input id="telefone" titulo="Telefone" tipo="tel" placeholder="(00) 00000-0000" inputMode="tel"
              maxLength={15} autoComplete="tel" {...propriedadesCampo('telefone')} onChange={alterar('telefone', mascararTelefone)} />
          </Campo>
          <Campo nome="dataInicio" erro={erroVisivel('dataInicio')}>
            <Input id="dataInicio" titulo="Início pretendido do convênio" tipo="date" min={new Date().toLocaleDateString('en-CA')}
              {...propriedadesCampo('dataInicio')} onChange={alterar('dataInicio')} />
          </Campo>
          <Campo nome="dataFim" erro={erroVisivel('dataFim')}>
            <Input id="dataFim" titulo="Término pretendido do convênio" tipo="date" min={dados.dataInicio || undefined}
              {...propriedadesCampo('dataFim')} onChange={alterar('dataFim')} />
          </Campo>
        </CardCadastro>

        <CardCadastro titulo="Dados do Supervisor de Estágio" subtitulo="Responsável pelo acompanhamento do estágio.">
          <Campo nome="nomeSupervisor" erro={erroVisivel('nomeSupervisor')}>
            <Input id="nomeSupervisor" titulo="Nome completo" tipo="text" placeholder="Ex.: Marcos Silva"
              maxLength={120} autoComplete="name" {...propriedadesCampo('nomeSupervisor')} onChange={alterar('nomeSupervisor')} />
          </Campo>
          <Campo nome="cargoSupervisor" erro={erroVisivel('cargoSupervisor')}>
            <Input id="cargoSupervisor" titulo="Cargo" tipo="text" placeholder="Ex.: Analista de sistemas"
              maxLength={100} autoComplete="organization-title" {...propriedadesCampo('cargoSupervisor')} onChange={alterar('cargoSupervisor')} />
          </Campo>
          <Campo nome="formacaoSupervisor" erro={erroVisivel('formacaoSupervisor')}>
            <Input id="formacaoSupervisor" titulo="Formação" tipo="text" placeholder="Ex.: Tecnologia em Sistemas"
              maxLength={120} {...propriedadesCampo('formacaoSupervisor')} onChange={alterar('formacaoSupervisor')} />
          </Campo>
          <Campo nome="telefoneSupervisor" erro={erroVisivel('telefoneSupervisor')}>
            <Input id="telefoneSupervisor" titulo="Telefone" tipo="tel" placeholder="(00) 00000-0000"
              maxLength={15} {...propriedadesCampo('telefoneSupervisor')} onChange={alterar('telefoneSupervisor', mascararTelefone)} />
          </Campo>
          <Campo nome="emailSupervisor" erro={erroVisivel('emailSupervisor')} className="campo-full">
            <Input id="emailSupervisor" titulo="E-mail" tipo="email" placeholder="supervisor@empresa.com.br"
              maxLength={160} {...propriedadesCampo('emailSupervisor')} onChange={alterar('emailSupervisor')} />
          </Campo>
        </CardCadastro>

        {tentouEnviar && Object.keys(erros).length > 0 && (
          <p className="cadastro-empresa-aviso" role="alert">Revise os campos destacados antes de continuar.</p>
        )}
        <div className="area-botao">
          <Button className="btn-proximo" texto="Próximo" onClick={avancar} />
        </div>
      </main>
      <Footer />
    </div>
  );
}

export default Dados;
