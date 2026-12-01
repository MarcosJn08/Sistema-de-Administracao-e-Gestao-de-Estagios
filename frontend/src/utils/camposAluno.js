export function mascararCampoAluno(campo, valor) {
  const digitos = valor.replace(/\D/g, '');
  switch (campo) {
    case 'cpf':
      return digitos.slice(0, 11).replace(/^(\d{3})(\d)/, '$1.$2')
        .replace(/^(\d{3}\.\d{3})(\d)/, '$1.$2').replace(/(\.\d{3})(\d{1,2})$/, '$1-$2');
    case 'matricula': return digitos.slice(0, 20);
    case 'identidade': return valor.replace(/[^0-9a-zA-Z.-]/g, '').toUpperCase().slice(0, 20);
    case 'periodoAno': return digitos.slice(0, 5).replace(/^(\d{4})(\d)/, '$1/$2');
    case 'telefone':
    case 'telefone_fixo':
      return digitos.slice(0, campo === 'telefone_fixo' ? 10 : 11)
        .replace(/^(\d{2})(\d)/, '($1) $2').replace(/(\d{4,5})(\d{4})$/, '$1-$2');
    default: return valor;
  }
}

export function validarCamposAluno(dados) {
  const erros = {};
  for (const [campo, valor] of Object.entries(dados)) {
    if (!valor) continue;
    const digitos = String(valor).replace(/\D/g, '');
    if (campo === 'cpf' && (digitos.length !== 11 || /^(\d)\1+$/.test(digitos) || [9, 10].some((pos) => {
      const soma = [...digitos.slice(0, pos)].reduce((total, numero, i) => total + Number(numero) * (pos + 1 - i), 0);
      return (soma * 10 % 11) % 10 !== Number(digitos[pos]);
    }))) erros[campo] = 'Informe um CPF válido.';
    if (campo === 'telefone' && ![10, 11].includes(digitos.length)) erros[campo] = 'Informe o telefone com DDD e 10 ou 11 dígitos.';
    if (campo === 'telefone_fixo' && digitos.length !== 10) erros[campo] = 'Informe o telefone fixo com DDD e 10 dígitos.';
    if (campo === 'cep' && digitos.length !== 8) erros[campo] = 'Informe um CEP com 8 dígitos.';
    if (campo === 'identidade' && !/\d/.test(valor)) erros[campo] = 'Informe o número da identidade.';
    if (campo === 'periodoAno' && !/^\d{4}\/[12]$/.test(valor)) erros[campo] = 'Use o formato AAAA/1 ou AAAA/2.';
    if (['dataNascimento', 'data_nascimento'].includes(campo) && new Date(valor + 'T00:00:00') >= new Date().setHours(0, 0, 0, 0)) {
      erros[campo] = 'A data de nascimento deve ser anterior à data de hoje.';
    }
  }
  return erros;
}
