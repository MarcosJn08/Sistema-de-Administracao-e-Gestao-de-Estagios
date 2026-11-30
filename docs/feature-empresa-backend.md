# SAGE — Empresas, convênios e vagas

Implementação da branch `feature/empresa-backend`. Todas as rotas usam o prefixo `/api`, sem `/v1`. O cadastro inicial e a vitrine de vagas são públicos; as demais rotas usam `Authorization: Bearer <token>` do Sanctum.

A vitrine, a gestão de vagas, as candidaturas do aluno e a triagem usam os dados da API nas telas existentes. A integração das telas de cadastro, convênios e estagiários não faz parte desta etapa.

## Preparação

1. Em `backend/`, execute `composer install` e `php artisan migrate`. Em um banco com dados, faça backup antes da migração. Não use `migrate:fresh` nesse banco.
2. Configure `FRONTEND_URL` para a origem do frontend, `QUEUE_CONNECTION=database` e o transporte de e-mail. Execute `php artisan queue:work` para enviar as notificações de decisão.
3. Garanta permissão de escrita em `storage/app/private`. Configure `upload_max_filesize` para pelo menos `5M` e `post_max_size` e o limite do proxy para pelo menos `32M`, para o currículo e os cinco anexos de até 5 MB, mais os demais campos do formulário.
4. Para popular o banco local com o cenário abaixo, rode os seeders sob demanda. Inicie o backend com `php artisan serve`. Para abrir as telas, rode `npm run dev` em `frontend/`; o Vite encaminha `/api` para `API_PROXY_TARGET` (padrão `http://127.0.0.1:8000`).

Para testes manuais sem SMTP externo, use `MAIL_MAILER=log` e confira o log após rodar o worker. Os arquivos não são anexados aos e-mails; o link aponta para o painel existente da empresa.

Se o banco local foi criado antes da PR #44, ele pode ter a tabela `users` em vez de `usuarios` e uma tabela `alunos` parcial (a migration antiga foi alterada depois de já constar como executada). Nesse caso, em um banco descartável, rode `php artisan migrate:fresh --seed`; em um banco com dados, reconcilie as tabelas antes de migrar, sem apagar as contas.

### Swagger / OpenAPI

Em `backend/`, rode `php artisan l5-swagger:generate` e abra [Swagger UI](http://localhost:8000/api/documentation) com o backend em execução. A especificação JSON está em `/api/docs`. Para testar rotas privadas, obtenha o token por `POST /api/auth/login` e cole apenas o valor de `token` em **Authorize**; o Swagger adiciona o prefixo `Bearer`. Use uma conta com o perfil indicado em cada operação.

As 27 operações estão agrupadas em **Empresas**, **Convênios**, **Vagas da empresa**, **Vitrine de vagas**, **Candidaturas** e **Triagem de candidatos**. Os atributos OpenAPI ficam em `backend/app/Http/Docs/Empresa/`, seguindo o padrão da autenticação. Use `php vendor/bin/phpunit --filter SwaggerEmpresaTest` para conferir a documentação contra as rotas registradas, incluindo autenticação, uploads e downloads.

### Dados de demonstração sob demanda

Em `backend/`, com as migrations aplicadas e uma senha de teste de pelo menos 8 caracteres em `AUTH_DEMO_PASSWORD` no `.env` local:

```sh
php artisan db:seed --class=AuthDemoSeeder
php artisan db:seed --class=EmpresaDemoSeeder
```

Se as contas de demonstração já existem, basta o segundo comando. Ele preserva as senhas existentes e vincula `empresa.demo@example.com` a uma concedente com convênio vigente, histórico e três PDFs fictícios. Também cria seis vagas abertas, uma em rascunho, uma pausada e uma encerrada. A vaga de Desenvolvimento Web recebe três candidaturas com currículos privados. O aluno `aluno.demo@aluno.ifnmg.edu.br` aparece na triagem e pode se candidatar a outras vagas do mesmo curso. Se já estiver vinculado a uma turma de curso ativo, o vínculo é preservado e as vagas usam esse curso. Os outros dois candidatos são fictícios e têm login desativado.

Na carga padrão local, `DatabaseSeeder` cria o cenário com a conta `contato@techinovacoes.com.br`. Para completar uma carga antiga, execute em `backend/`:

```sh
php artisan db:seed --class=EmpresaDemoSeeder
```

O comando reconhece a conta pelo registro de origem de demonstração no histórico do convênio. Se houver uma única vaga elegível para a vitrine, acrescenta as cinco vagas de demonstração no mesmo curso ativo e convênio vigente, preservando as vagas, candidaturas e edições existentes. O registro do complemento no histórico permite reexecutar o comando sem duplicar vagas, mesmo após editar seus títulos.

Rode somente em `local` ou `testing`, de preferência em banco dedicado. O seeder não envia e-mails nem sobrescreve cadastros conflitantes. Se o cenário já foi carregado, repetir o comando não duplica registros nem desfaz alterações feitas durante a demonstração.

Se `empresa.demo@example.com` já estiver vinculada a uma concedente e você quiser só popular a triagem de uma das vagas existentes, use:

```sh
php artisan db:seed --class=CandidaturasEmpresaDemoSeeder
```

Esse comando escolhe a primeira vaga publicada, sem candidaturas e compatível com o curso do aluno demo, e informa seu ID. Se o aluno ainda não tiver vínculo, cria um no curso da vaga. São adicionadas três candidaturas e seus currículos fictícios, sem mudar a empresa, o convênio, as vagas ou as senhas. Não execute `AuthDemoSeeder` novamente se as contas já existem.

Para testes, use as factories em `backend/database/factories/`, por exemplo `Convenio::factory()->vencido()->create()` ou `Candidatura::factory()->create()`. As factories de documentos e candidaturas geram referências no banco; para testar o download, grave um PDF no disco de teste ou use o seeder de demonstração.

## Cadastros externos

| Método e rota | Acesso | Operação |
| --- | --- | --- |
| `POST /api/empresas/cadastro` | Público, limitado a 5 tentativas/min por IP | Cria conta de empresa, concedente, proposta pendente e documentos em uma operação. |
| `GET /api/empresas/me` | Empresa autenticada | Retorna o próprio cadastro e o identificador, status efetivo e vencimento do convênio. Não há consulta pública por CNPJ/CPF. |
| `PUT /api/empresas/me` | Empresa | Atualiza os dados de contato, endereço, atividade e, para PJ, representante. |
| `POST /api/empresas/me/reenviar` | Empresa, com proposta devolvida | Substitui os arquivos indicados (opcionais), registra o reenvio e volta para análise. |

O cadastro é `multipart/form-data`. Envie `tipo` (`juridica` ou `fisica`), `razao_social` (nome completo para PF), `cnpj_cpf`, `ramo_atividade`, `email`, `password`, `telefone`, `endereco`, `cidade`, `estado`, `cep` e `declaracao=1`. `nome_fantasia` é opcional. A senha tem ao menos 8 caracteres, com maiúscula, minúscula e número, e no máximo 72 bytes.

- **PJ:** `representante_legal`, `cpf_representante`, `contrato_social`, `certidao_receita` e `comprovante_endereco`. O CNPJ aceita o formato numérico ou alfanumérico, com ou sem máscara.
- **PF:** `registro_profissional` (documento profissional ou de identificação) e `comprovante_endereco`. O representante é o próprio titular; o login usa o e-mail.

O servidor valida os dígitos verificadores, tamanho, extensão e MIME dos arquivos (`PDF`, `PNG`, `JPG/JPEG`, até 5 MB). A autenticação do cadastro externo é liberada imediatamente para acompanhamento, mas não autoriza publicação de vaga. Tipo, documento de identificação, nome legal e e-mail de acesso não podem ser alterados na rota de edição cadastral. Para reenviar, salve primeiro as correções cadastrais, anexe apenas o que mudou e mande `declaracao=1`.

Os documentos ficam em `storage/app/private/documentos_empresa`, com nome gerado pelo servidor. O caminho de disco não aparece no JSON. A API só envia o arquivo como anexo autenticado para o Diretor ou o titular do convênio. Substituições preservam as versões anteriores e o backup `sage:backup` inclui essa pasta.

## Convênios — RN11 e RN12

| Método e rota | Acesso | Operação |
| --- | --- | --- |
| `GET /api/convenios` | Diretor / empresa titular | Lista paginada. Filtros: `busca`, `status`, `page`, `per_page` (máximo 50). |
| `GET /api/convenios/{id}` | Diretor / empresa titular autenticada | Detalhes, documentos e histórico, inclusive pareceres. A empresa só acessa o próprio convênio em qualquer status; convênio de outra empresa retorna 404. |
| `GET /api/convenios/{id}/documentos/{documento}/download` | Diretor / empresa titular | Download privado e restrito àquele convênio. |
| `PUT /api/convenios/{id}` | Diretor | Altera `numero_processo` (string de até 80 caracteres ou `null`); não altera status nem datas. |
| `POST /api/convenios/{id}/homologar` | Diretor | Homologa uma proposta pendente. |
| `POST /api/convenios/{id}/devolver` | Diretor | Recebe `itens_pendencia` (lista de 1 a 12 itens) e `parecer` obrigatório. |
| `POST /api/convenios/{id}/rejeitar` | Diretor | Rejeita uma proposta pendente com `parecer` obrigatório. |
| `POST /api/convenios/{id}/renovar` | Diretor | Recebe `termo_renovacao` aprovado (PDF multipart de até 5 MB). |

Estados: `PENDENTE_ANALISE`, `AJUSTES_SOLICITADOS`, `ATIVO`, `EXPIRADO` e `REJEITADO`. Após devolução, a empresa deve reenviar para que a Direção decida novamente. Eventos de decisão registram autor, parecer e checklist, quando aplicáveis, e geram e-mail assíncrono para o contato do cadastro vinculado.

A data vigente usa o fuso de Almenara. A homologação inicia no dia da decisão, com vencimento inclusive após cinco anos. A renovação soma cinco anos ao vencimento vigente; se já expirou, abre nova vigência de cinco anos a partir de hoje. Datas de 29/02 são ajustadas para o último dia de fevereiro quando necessário. Reenviar o mesmo termo não estende duas vezes a vigência. A expiração é calculada nas consultas e nas regras de uso, sem depender de cron.

A migração reaproveita `empresas_concedentes`. Status legados sem datas são trazidos sem inventar prazos; os marcados como ativos vão para conferência da Direção no novo painel. A compatibilidade com estágios legados sem conta vinculada permanece, mas só um convênio homologado e vigente permite publicar vagas. A migração não tenta vincular contas existentes automaticamente pelo CNPJ ou e-mail.

## Vagas da empresa

| Método e rota | Operação |
| --- | --- |
| `GET /api/empresa/vagas` | Lista as próprias vagas, filtra por `busca`, `status` e `area`, aceita `page` e `per_page` e retorna métricas. |
| `GET /api/empresa/vagas/cursos` | Lista cursos ativos do catálogo existente. |
| `POST /api/empresa/vagas` | Cria um rascunho para a empresa autenticada. |
| `GET /api/empresa/vagas/{id}` | Detalhes da própria vaga, com total e contagem por status de candidatura. |
| `PUT /api/empresa/vagas/{id}` | Atualiza os campos informados da própria vaga. Não permite reduzir a quantidade para menos que o número de candidatos aprovados. |
| `PATCH /api/empresa/vagas/{id}/status` | Recebe `status`: `ativa`, `pausada` ou `encerrada` nas transições permitidas. |

Cada vaga atende um `curso_id`. Envie `titulo`, `area`, `modalidade` (`presencial`, `remoto`, `hibrido`), `tipo_estagio` (`obrigatorio`, `nao_obrigatorio`), `localizacao`, `carga_horaria_semanal`, `quantidade`, `descricao` e `requisitos` (lista não vazia). `bolsa`, `horario` e `beneficios` são opcionais. `curriculo_obrigatorio` é um booleano aceito apenas na criação, com padrão `false` inclusive para vagas já cadastradas. Empresa, status inicial e data da primeira publicação são definidos no servidor. Uma vaga com candidaturas não pode trocar de curso.

Rascunho → publicar ou encerrar; ativa → pausar ou encerrar; pausada → retomar ou encerrar. Encerrar é definitivo. Publicar/retomar exige curso ativo e convênio vigente. Uma vaga já marcada como ativa fica com `publicada=false` e some da vitrine se deixar de cumprir essas condições.

As métricas vêm dos registros de `candidaturas` (`em_analise`, `aprovado`, `reprovado`), não de dados simulados.

A listagem do painel retorna `data.items`, `data.pagina`, `data.paginas`, `data.total`, `data.de` e `data.ate`. Os contadores do painel refletem o conjunto autorizado, antes dos filtros. `401` indica falta de sessão, `403` perfil sem acesso, `404` um registro inexistente ou não pertencente à empresa, e `422` validações ou transições inválidas.

## Vitrine, candidaturas e triagem

| Método e rota | Acesso | Operação |
| --- | --- | --- |
| `GET /api/vagas` | Público | Vitrine paginada, filtrável por `curso_id`, `modalidade` e `busca` (título, área ou empresa). |
| `GET /api/vagas/cursos` | Público | Cursos com vagas na vitrine. |
| `GET /api/vagas/{id}` | Público | Detalhes completos da vaga publicada. |
| `GET /api/aluno/perfil` | Aluno | Consulta a formação oficial e o perfil da conta autenticada. |
| `PATCH /api/aluno/perfil` | Aluno | Atualiza os campos editáveis da própria conta, sem alterar a formação acadêmica. |
| `POST /api/vagas/{id}/candidatar` | Aluno | Envia `carta_apresentacao` (até 2.000 caracteres) em `multipart/form-data`, com perfil, anexos opcionais e `curriculo` (PDF de até 5 MB). O currículo só é exigido quando a vaga tem `curriculo_obrigatorio=true`. |
| `GET /api/aluno/candidaturas` | Aluno | Histórico próprio, com filtros `vaga_id`, `status` e `busca`, e o curso vinculado à conta. |
| `GET /api/aluno/candidaturas/{id}/curriculo` | Aluno titular | Download privado do próprio currículo enviado. |
| `GET /api/aluno/candidaturas/{id}/anexos/{anexo}/download` | Aluno titular | Download privado de um anexo da própria candidatura. |
| `GET /api/empresa/vagas/{id}/candidatos` | Empresa dona da vaga | Inscritos com filtros `status`, `busca` (nome) e métricas anteriores aos filtros. |
| `GET /api/empresa/candidatos/{id}` | Empresa dona da vaga | Dados acadêmicos, carta e `curriculo.url` para download autenticado, se enviado. `{id}` é o ID da candidatura, não do aluno. |
| `GET /api/empresa/candidatos/{id}/curriculo` | Empresa dona da vaga | Download autenticado do PDF. |
| `GET /api/empresa/candidatos/{id}/anexos/{anexo}/download` | Empresa dona da vaga | Download autenticado de um anexo da candidatura. |
| `PATCH /api/empresa/candidaturas/{id}/status` | Empresa dona da vaga | Recebe `status`: `em_analise`, `aprovado` ou `reprovado`. Uma nova aprovação além da quantidade ofertada retorna `422`. |

As listagens paginadas aceitam `page` e `per_page` (até 50) e retornam `data.items`, `data.pagina`, `data.paginas` e `data.total`. Vagas pausadas, encerradas, com curso inativo ou convênio fora da vigência não aparecem na vitrine, mas candidaturas anteriores continuam disponíveis no histórico e na triagem. O curso da inscrição é conferido pelo vínculo oficial `alunos → turmas → cursos`, nunca pelo formulário. Conta sem vínculo ou curso incompatível retorna `422`; inscrição duplicada retorna `409`. A restrição única de `vaga_id` e `aluno_id` da migration existente reforça essa regra.

O formulário também envia `resumo` (até 1.000 caracteres), `experiencia` (até 3.000), `habilidades[]` (até 30 itens de 160 caracteres) e `anexos[]` (até cinco arquivos PDF, PNG ou JPG, de até 5 MB cada). A API grava uma cópia desses dados na candidatura. Alterações posteriores no perfil não modificam esses campos nas inscrições já enviadas.

O perfil do aluno guarda foto, telefone, endereço, CEP, resumo, habilidades e experiência por conta no banco. Os anexos ainda não enviados permanecem no navegador. Se o telefone ou a foto só existirem no armazenamento local daquela conta, é preciso salvar o perfil novamente no mesmo navegador para vinculá-los à conta. O perfil acadêmico, o histórico e a triagem consultam a mesma fonte oficial (`usuarios → alunos → turmas → cursos`), sem formação do protótipo. A empresa titular pode ver a foto e o telefone atuais no detalhe das candidaturas, inclusive as antigas. CPF, endereço e CEP não são compartilhados na triagem.

O campo de currículo sempre aparece no formulário. Se a vaga exigir currículo, a ausência do PDF retorna `422` no campo `curriculo`. Quando a inscrição não tem currículo, a API retorna `curriculo: null` no histórico e no detalhe da triagem, e o download retorna `404`. A migração do currículo opcional não altera os PDFs já enviados. Ela não pode ser revertida enquanto houver inscrições sem currículo, pois o esquema anterior não comporta essas inscrições.

Os arquivos ficam em `storage/app/private/curriculos`, com nomes de disco gerados pelo servidor. O caminho físico não aparece no JSON e a pasta faz parte do `sage:backup`. A migração de perfil e anexos adiciona campos opcionais; inscrições antigas continuam acessíveis e mantêm seus currículos, sem dados ou documentos retroativos inventados. Dados do antigo protótipo compartilhado entre contas não são importados. Favoritos continuam locais ao navegador e separados por conta; ao abrir um favorito a tela consulta a API para conferir se a vaga segue publicada.

Ao mudar um candidato aprovado para `em_analise` ou `reprovado`, uma posição é liberada. Repetir a aprovação de um candidato já aprovado não ocupa outra posição. A edição da quantidade e a triagem bloqueiam a mesma vaga durante suas transações. O sistema não desfaz aprovações antigas automaticamente.

O `EmpresaDemoSeeder` cria o vínculo acadêmico da conta demo, quando necessário. Se estiver usando apenas o `AuthDemoSeeder`, a Direção pode vincular a conta com `POST /api/alunos` (`usuario_id`, `turma_id`, `matricula`, `cpf`). O aluno deve estar no mesmo curso da vaga.

## Referência das telas existentes

| Tela | Como os dados correspondem à API |
| --- | --- |
| Cadastro da empresa | `razaoSocial` → `razao_social`, `nomeEmpresa` → `nome_fantasia`, `cnpj` → `cnpj_cpf`, `ramoAtividade` → `ramo_atividade`, `emailEmpresa` → `email`, `senha` → `password`, `uf` → `estado`. O protótipo PJ coleta dados do supervisor e um só PDF; a API atual pede os dados e documentos separados por tipo descritos acima. O período informado no protótipo não define a vigência oficial, que começa na homologação. |
| Painel de convênios | `documento`, `razaoSocial` e `representante` correspondem a `empresa.cnpj_cpf`, `empresa.razao_social` e `empresa.representante_legal`; `inicio`/`vencimento` correspondem a `data_inicio`/`data_vencimento`. A API calcula a vigência em vez de aceitar datas editadas no formulário. |
| Gestão de vagas e vitrine | `tipoContrato` → `tipo_estagio`, `cargaHoraria` → `carga_horaria_semanal` (número), `bolsaAuxilio` → `bolsa` (decimal), `vagasDisponiveis` → `quantidade`, `competencias` → `requisitos`. A vaga precisa de curso escolhido por `curso_id`; área não substitui curso. O período do estágio e o prazo de inscrição do protótipo ainda não são campos da API. |
| Candidaturas e triagem | `cartaApresentacao` corresponde a `carta_apresentacao`, `dataInscricao` a `data_candidatura`. **Exigir currículo em PDF** corresponde a `curriculo_obrigatorio`; a triagem usa a candidatura como identificador. Nome, curso, e-mail, matrícula e turma vêm dos registros acadêmicos, não dos dados simulados do perfil. |

## Verificação

```sh
# backend/
php vendor/bin/phpunit --group empresa
php vendor/bin/phpunit
composer validate --no-check-publish
```

O grupo `empresa` inclui os testes de integração originais e as matrizes em `backend/tests/Feature/Empresas/`. Cada combinação roda como um caso separado, incluindo:

- permissão por rota e perfil, acesso à própria empresa e rejeição de acesso a recursos de outra empresa;
- cadastro PJ/PF, normalização de CPF/CNPJ, limites dos campos e documentos, identidade imutável e proteção contra duplicidade;
- decisões do convênio, início e vencimento no fuso de Almenara, renovação, histórico e limpeza de arquivos em falha;
- criação, edição, estados da vaga, requisitos de publicação, filtros e ordenação da vitrine;
- elegibilidade do aluno, limites de carta e PDF, triagem, histórico, download privado e restrições de integridade do banco.

O `phpunit.xml` força SQLite em memória. Os testes que gravam arquivos usam um disco de teste, e as notificações são simuladas. Esses testes não executam no MySQL local nem substituem uma validação de concorrência no MySQL.

Roteiro pela API (para as rotas privadas, obtenha o token com `POST /api/auth/login` usando `identifier` e `password`):

1. Envie `POST /api/empresas/cadastro` com os dados e documentos. Como Diretor, consulte `GET /api/convenios` e teste devolução e download.
2. Como empresa, atualize `PUT /api/empresas/me` e reenvie. Como Diretor, homologue e, se precisar, renove anexando o termo.
3. Como empresa, crie e publique uma vaga via `/api/empresa/vagas`. Confira a vitrine em `GET /api/vagas`. Ao pausar ou encerrar a vaga ela deve sair da vitrine.
4. Com uma vaga publicada e um aluno do mesmo curso, envie a candidatura com `POST /api/vagas/{id}/candidatar`. Consulte o histórico em `GET /api/aluno/candidaturas`.
5. Como empresa titular, consulte os inscritos, abra o detalhe, baixe o currículo e mude o status pelas rotas de triagem. Verifique o novo status no histórico do aluno e que outra empresa não acessa a candidatura.

Pelas telas integradas: `/sage/empresa` → **Nova Vaga** → **Salvar rascunho** → **Publicar vaga** na tabela e confirmar; `/sage/vagas` → **Ver vaga** → **Candidatar-se**; painel da empresa → **Gerenciar Candidatos** → **Ver Perfil**. Enquanto a vaga está em rascunho, a interface orienta a publicação em vez de abrir a triagem. A decisão aparece no histórico do aluno em `/sage/aluno/candidaturas`.
### Cadastro: gerar e anexar a solicitação de convênio

Na segunda etapa do cadastro, a concedente gera a minuta da solicitação, visualiza ou baixa o PDF e anexa a versão assinada junto com os comprovantes exigidos. O número mostrado na confirmação é o ID do convênio retornado pela API; o cadastro segue pendente de análise. O sistema não verifica a autenticidade da assinatura nem homologa o convênio automaticamente.

Na interface da Direção, abra **Empresas → Avaliar proposta** para consultar a solicitação e seus anexos e registrar a decisão. Em **Ver detalhes**, consulte o histórico. O diretor também pode editar o número do processo e renovar um convênio homologado mediante envio do termo de renovação em PDF.

Para a empresa, o atalho **Conferir situação do convênio** abre o acompanhamento após o login. Lá ficam o protocolo, a situação atual, o parecer, os anexos e o reenvio, quando permitido. O e-mail avisa sobre a decisão e aponta para a tela autenticada correspondente, sem incluir o parecer.

Somente empresas com convênio vigente têm acesso à gestão de vagas, candidaturas e estágios. Empresas com propostas pendentes ou devolvidas usam **Meu convênio**. A proposta rejeitada abre uma tela própria com o motivo e a opção de iniciar nova tentativa com a mesma conta; após o reenvio, ela volta para análise sem liberar as demais funções.

- `POST /api/empresas/cadastro/previa`: retorna a minuta em PDF sem criar registros e sem receber a senha.
- `POST /api/empresas/cadastro`: recebe a solicitação em `solicitacao_assinada` (PDF de até 5 MB), junto aos demais anexos. Para aceitar o máximo combinado dos quatro arquivos no PHP, configure `upload_max_filesize` para pelo menos `5M` e `post_max_size` acima de `20M`.

### Notificações das decisões e teste com Mailpit

Ao homologar, rejeitar ou devolver uma proposta para correções, a API registra a decisão e agenda `NotificarDecisaoConvenioJob` após a transação. O e-mail vai para o endereço da conta da empresa. Homologação e devolução apontam para `/sage/empresa/convenio`; rejeição aponta para `/sage/empresa/convenio-rejeitado`. As rotas pedem login, preservam o destino durante a autenticação e não incluem o parecer no e-mail.

Para conferir o envio localmente:

1. Inicie `mailpit` e abra `http://localhost:8025`.
2. Em `backend/.env`, configure `MAIL_MAILER=smtp`, `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025`, `MAIL_USERNAME=null`, `MAIL_PASSWORD=null`, `MAIL_SCHEME=null`, `FRONTEND_URL=http://localhost:5173` e, para entrega imediata local, `QUEUE_CONNECTION=sync`. Depois rode `php artisan config:clear` em `backend/`.
3. Com o backend e o frontend iniciados, cadastre uma empresa usando um e-mail que você consiga identificar no Mailpit. Entre como Diretor e abra **Empresas → Avaliar proposta**. Para homologar, anexe antes os dois documentos revisados exigidos; para rejeitar ou devolver para correções, informe o parecer.
4. No Mailpit, abra a mensagem recebida e confira o destinatário, o assunto e o destino do link. Abra o link sem sessão para confirmar o redirecionamento ao login; entre com a mesma conta da empresa e confirme o retorno à tela adequada.

Para exercitar a fila assíncrona em vez de `sync`, use `QUEUE_CONNECTION=database`, mantenha o Mailpit ativo e rode `php artisan queue:work` em outro terminal. O teste automatizado simula fila e e-mail, sem enviar mensagens ao Mailpit:

```sh
# backend/
php vendor/bin/phpunit --filter ConvenioEmpresaTest
```

O teste verifica os três caminhos de decisão, o destinatário, o aviso e o link gerado para cada tela.
