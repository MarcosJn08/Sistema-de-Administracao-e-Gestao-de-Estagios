import { mascararCampoAluno, validarCamposAluno } from './camposAluno.js';

const somenteDigitos = (valor) => String(valor ?? '').replace(/\D/g, '');
const normalizarCnpj = (valor) => String(valor ?? '').toUpperCase().replace(/[^A-Z0-9]/g, '');

let rascunho;
export const obterCadastroEmpresa = () => rascunho;
export function guardarCadastroEmpresa(dados) {
  rascunho = dados;
}
export const mascararCpf = (valor) => mascararCampoAluno('cpf', valor);

export function mascararCnpj(valor) {
  const texto = normalizarCnpj(valor).slice(0, 14);
  return [texto.slice(0, 2), texto.slice(2, 5), texto.slice(5, 8), texto.slice(8, 12), texto.slice(12)]
    .map((parte, indice) => parte ? `${['', '.', '.', '/', '-'][indice]}${parte}` : '').join('');
}

export function mascararCep(valor) {
  return somenteDigitos(valor).slice(0, 8).replace(/^(\d{5})(\d)/, '$1-$2');
}

export function mascararTelefone(valor) {
  const digitos = somenteDigitos(valor).slice(0, 11);
  if (digitos.length <= 2) return digitos.replace(/^(\d{1,2})/, '($1');
  if (digitos.length <= 6) return digitos.replace(/^(\d{2})(\d+)/, '($1) $2');
  if (digitos.length <= 10) return digitos.replace(/^(\d{2})(\d{4})(\d+)/, '($1) $2-$3');
  return digitos.replace(/^(\d{2})(\d{5})(\d+)/, '($1) $2-$3');
}

export function cnpjValido(valor) {
  const cnpj = normalizarCnpj(valor);
  if (!/^[A-Z0-9]{12}[0-9]{2}$/.test(cnpj) || /^(.)\1{13}$/.test(cnpj)) return false;

  const calcularDigito = (base, pesos) => {
    const soma = base.split('').reduce((total, caractere, indice) => total + (caractere.charCodeAt(0) - 48) * pesos[indice], 0);
    const resto = soma % 11;
    return resto < 2 ? 0 : 11 - resto;
  };
  const primeiro = calcularDigito(cnpj.slice(0, 12), [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
  const segundo = calcularDigito(`${cnpj.slice(0, 12)}${primeiro}`, [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
  return cnpj.endsWith(`${primeiro}${segundo}`);
}

export function validarCadastroEmpresa(dados) {
  const erros = {};
  const texto = (campo) => String(dados[campo] ?? '').trim();
  const emailValido = (valor) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(valor);

  if (texto('razaoSocial').length < 3) erros.razaoSocial = dados.tipo === 'fisica' ? 'Informe o nome completo.' : 'Informe a razão social.';
  if (dados.tipo === 'fisica') {
    if (!texto('cnpj') || validarCamposAluno({ cpf: dados.cnpj }).cpf) erros.cnpj = 'Informe um CPF válido.';
  } else {
    if (!cnpjValido(dados.cnpj)) erros.cnpj = 'Informe um CNPJ válido.';
    if (texto('representante').length < 3) erros.representante = 'Informe o nome do representante legal.';
    if (!texto('cpfRepresentante') || validarCamposAluno({ cpf: dados.cpfRepresentante }).cpf) erros.cpfRepresentante = 'Informe um CPF válido.';
  }
  if (texto('ramoAtividade').length < 3) erros.ramoAtividade = 'Informe o ramo de atividade.';
  if (!emailValido(texto('emailEmpresa'))) erros.emailEmpresa = 'Informe um e-mail válido.';
  if (!/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).{8,}$/.test(String(dados.senha ?? ''))) {
    erros.senha = 'Use ao menos 8 caracteres, com maiúscula, minúscula e número.';
  } else if (new TextEncoder().encode(dados.senha).length > 72) {
    erros.senha = 'A senha deve ter até 72 bytes.';
  }
  if (texto('endereco').length < 5) erros.endereco = 'Informe o endereço completo.';
  if (somenteDigitos(dados.cep).length !== 8) erros.cep = 'Informe um CEP com 8 números.';
  if (texto('cidade').length < 2) erros.cidade = 'Informe a cidade.';
  if (!texto('uf')) erros.uf = 'Selecione a UF.';
  if (![10, 11].includes(somenteDigitos(dados.telefone).length)) erros.telefone = 'Informe um telefone com DDD.';
  if (!texto('dataInicio')) erros.dataInicio = 'Informe a data de início.';
  if (!texto('dataFim')) erros.dataFim = 'Informe a data de término.';
  if (texto('dataInicio') && texto('dataFim') && dados.dataFim <= dados.dataInicio) {
    erros.dataFim = 'A data de término deve ser posterior à data de início.';
  }
  const hoje = new Date().toLocaleDateString('en-CA');
  if (texto('dataInicio') && dados.dataInicio < hoje) erros.dataInicio = 'O início pretendido não pode ser anterior à data de hoje.';
  if (/^\d{4}-\d{2}-\d{2}$/.test(texto('dataInicio')) && texto('dataFim')) {
    const limite = new Date(`${dados.dataInicio}T12:00:00`);
    limite.setFullYear(limite.getFullYear() + 5);
    if (!Number.isNaN(limite.getTime()) && dados.dataFim > limite.toLocaleDateString('en-CA')) erros.dataFim = 'O término não pode ultrapassar 5 anos após o início.';
  }
  if (!texto('numero')) erros.numero = 'Informe o número do endereço.';
  if (!texto('bairro')) erros.bairro = 'Informe o bairro.';
  if (!texto('identidadeResponsavel')) erros.identidadeResponsavel = 'Informe a identidade do responsável legal.';
  if (dados.tipo === 'fisica') {
    for (const campo of ['habilitacao', 'conselho', 'registro', 'periodoOferta']) if (!texto(campo)) erros[campo] = 'Preencha este campo da ficha cadastral.';
    if (!dados.cursos?.length) erros.cursos = 'Selecione ao menos um curso.';
    if (!Number.isInteger(Number(dados.limiteEstagiarios)) || Number(dados.limiteEstagiarios) < 1 || Number(dados.limiteEstagiarios) > 10) erros.limiteEstagiarios = 'Informe de 1 a 10 estagiários.';
  } else if (!texto('cargoRepresentante')) erros.cargoRepresentante = 'Informe o cargo do representante.';
  if (texto('nomeSupervisor').length < 3) erros.nomeSupervisor = 'Informe o nome completo do supervisor.';
  if (texto('cargoSupervisor').length < 2) erros.cargoSupervisor = 'Informe o cargo do supervisor.';
  if (texto('formacaoSupervisor').length < 2) erros.formacaoSupervisor = 'Informe a formação do supervisor.';
  if (![10, 11].includes(somenteDigitos(dados.telefoneSupervisor).length)) erros.telefoneSupervisor = 'Informe o telefone do supervisor com DDD.';
  if (!emailValido(texto('emailSupervisor'))) erros.emailSupervisor = 'Informe um e-mail válido.';

  return erros;
}

export const cadastroEmpresaVazio = {
  tipo: 'juridica', razaoSocial: '', nomeEmpresa: '', cnpj: '', ramoAtividade: '', emailEmpresa: '', senha: '',
  endereco: '', representante: '', cpfRepresentante: '',
  numero: '', complemento: '', bairro: '', fax: '', identidadeResponsavel: '', cargoRepresentante: '',
  habilitacao: '', conselho: '', registro: '', cursos: [], limiteEstagiarios: '', periodoOferta: '',
  remuneracao: false, alimentacao: false, hospedagem: false, transporte: false,
  cep: '', cidade: '', uf: '', telefone: '', dataInicio: '', dataFim: '',
  nomeSupervisor: '', cargoSupervisor: '', formacaoSupervisor: '', telefoneSupervisor: '', emailSupervisor: '',
};

export function dadosEmpresaApi(dados) {
  return {
    tipo: dados.tipo,
    razao_social: dados.razaoSocial.trim(),
    ...(dados.tipo === 'juridica' && {
      nome_fantasia: dados.nomeEmpresa?.trim() || '',
      representante_legal: dados.representante.trim(),
      cpf_representante: somenteDigitos(dados.cpfRepresentante),
    }),
    cnpj_cpf: dados.tipo === 'fisica' ? somenteDigitos(dados.cnpj) : normalizarCnpj(dados.cnpj),
    ramo_atividade: dados.ramoAtividade.trim(),
    email: dados.emailEmpresa.trim(),
    telefone: somenteDigitos(dados.telefone),
    endereco: dados.endereco.trim(),
    cidade: dados.cidade.trim(),
    estado: dados.uf,
    cep: somenteDigitos(dados.cep),
    numero: dados.numero?.trim() || '', complemento: dados.complemento?.trim() || '', bairro: dados.bairro?.trim() || '',
    fax: somenteDigitos(dados.fax), cargo_representante: dados.cargoRepresentante?.trim() || '',
    identidade_responsavel: dados.identidadeResponsavel?.trim() || '',
    habilitacao: dados.habilitacao?.trim() || '', conselho_fiscalizacao: dados.conselho?.trim() || '',
    numero_registro: dados.registro?.trim() || '', cursos_ofertados: dados.cursos || [],
    limite_estagiarios: dados.limiteEstagiarios || '', periodo_oferta: dados.periodoOferta?.trim() || '',
    remuneracao: dados.remuneracao ? 1 : 0, alimentacao: dados.alimentacao ? 1 : 0,
    hospedagem: dados.hospedagem ? 1 : 0, transporte: dados.transporte ? 1 : 0,
    inicio_pretendido: dados.dataInicio, fim_pretendido: dados.dataFim,
  };
}

export function validarDocumentoCadastro(arquivo, apenasPdf = false) {
  if (!arquivo) return 'Selecione um arquivo.';
  const tipos = apenasPdf ? { pdf: 'application/pdf' } : {
    pdf: 'application/pdf', png: 'image/png', jpg: 'image/jpeg', jpeg: 'image/jpeg',
  };
  const mime = tipos[arquivo.name.split('.').pop()?.toLowerCase()];
  if (!mime || (arquivo.type && arquivo.type !== mime)) return apenasPdf ? 'Envie a solicitação no formato PDF.' : 'Envie um arquivo em PDF, PNG ou JPG.';
  if (arquivo.size <= 0) return 'O arquivo selecionado está vazio.';
  if (arquivo.size > 5 * 1024 * 1024) return 'Cada arquivo deve ter no máximo 5 MB.';
  return '';
}

export function formatarTamanhoArquivo(bytes) {
  const tamanho = Number(bytes) || 0;
  if (tamanho < 1024) return `${tamanho} B`;
  if (tamanho < 1024 * 1024) return `${(tamanho / 1024).toFixed(1)} KB`;
  return `${(tamanho / 1024 / 1024).toFixed(1)} MB`;
}
