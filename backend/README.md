# SAGE — API de gestão de estágios

Backend Laravel 13 / PHP 8.5 (versão usada na validação e na CI) com autenticação Sanctum por Bearer token. Os endpoints ficam em `/api`. Não é necessário executar npm para usar esta API.

## Instalação local

```bash
composer setup
php artisan sage:criar-diretor diretor@ifnmg.edu.br --nome="Diretor"
php artisan serve
```

`composer setup` instala as dependências, cria `.env` se necessário, gera a chave e executa migrations. Em instalações existentes, preserve `APP_KEY`: use `composer install` e `php artisan migrate`, sem executar `composer setup` novamente.

### Contas para apresentação

Execute dentro de `backend`, em ambiente `local` ou `testing`, após as migrations:

```bash
php artisan db:seed
```

A senha das seis contas é `password`.

| E-mail | Perfil e cenário inicial |
| --- | --- |
| `trs@aluno.ifnmg.edu.br` | Aluno de Sistemas de Informação com cadastro preenchido, ficha em análise pela Direção e vaga disponível para candidatura após aprovação. |
| `kvr@aluno.ifnmg.edu.br` | Aluno com candidatura aprovada, estágio em análise e TCE/plano aguardando revisão do professor. |
| `grv@aluno.ifnmg.edu.br` | Aluno de Enfermagem em estágio de campo ativo, com 72 de 400 horas registradas. |
| `mjrs@aluno.ifnmg.edu.br` | Aluno com 400 horas e documentos aprovados, pronto para o diretor homologar a conclusão e emitir a certidão oficial. |
| `marcos.vinicius@ifnmg.edu.br` | Professor vinculado aos três estágios, com revisão documental e supervisão de campo disponíveis. |
| `joaquim.neto@ifnmg.edu.br` | Diretor com acesso à análise de fichas, documentos e homologação. |

O seeder cria cursos, turmas, empresa com convênio vigente, supervisor, vaga, perfis completos e PDFs privados próprios para o cenário. É executado automaticamente ao final de `DatabaseSeeder` com `php artisan db:seed`. Também pode ser executado isoladamente com `php artisan db:seed --class=ApresentacaoSeeder`. A repetição preserva os estágios, documentos, frequências e alterações da apresentação; reativa somente essas seis contas e garante novamente a senha `password`. Contas preexistentes com outro perfil causam rollback, sem conversão de perfil.

### Consolidação da tabela `usuarios`

A migração mantém `nome`, `perfil` e `status`; remove `name`, `role` e `is_active` do banco. As chaves legadas da API são derivadas das colunas mantidas, sem exigir mudança no frontend. Os IDs, vínculos, hashes de senha e tokens válidos são preservados.

Em banco existente, **faça backup e interrompa requisições e workers durante a atualização do código e a migração**. A migração usa o nome legado apenas quando `nome` estiver vazio. Valor inativo em qualquer campo de atividade prevalece; contas sem perfil ficam inativas. Se houver perfis inválidos ou divergentes, a migração para antes da remoção e informa os IDs a revisar. Confirme o perfil correto desses registros antes de tentar novamente. O rollback recria as colunas legadas a partir dos valores consolidados; somente o backup preserva os valores divergentes que existiam antes.

O comando de criação do diretor solicita a senha de forma oculta. Não há senha administrativa padrão. O seeder é opcional (`php artisan db:seed`), idempotente e executa apenas em `local`/`testing`; cria cursos, turmas, empresas de demonstração e as seis contas de apresentação descritas acima. Contas antigas não são removidas: se o antigo `admin@sage.test` já existir, altere sua senha ou desative-o.

Para entregar notificações de documentos, configure `FRONTEND_URL` com a origem pública da SPA e o transporte Laravel Mail (`MAIL_MAILER`, credenciais do provedor e remetente). Após as migrations, mantenha um worker supervisionado para essa fila: `php artisan queue:work documentos --queue=documentos`. Este worker é separado do worker da fila padrão. Se o host não aceitar timeout de jobs (por exemplo, Windows), configure também um timeout de conexão/SMTP menor do que o `retry_after` de 90 segundos.

Configure `CORS_ALLOWED_ORIGINS` com as origens do front-end separadas por vírgula. A autenticação usa token, sem cookies de sessão cross-origin. Todas as requisições protegidas precisam de `Authorization: Bearer <token>`. O token expira em 120 minutos por padrão (configurável por `SANCTUM_TOKEN_EXPIRATION`, em minutos); logout revoga o token atual. Alterar senha ou desativar a conta revoga todos os tokens. Usuários inativos são bloqueados mesmo quando ainda possuem um token.

## Convenções da API

URL local: `http://127.0.0.1:8000`. As tabelas abaixo incluem o prefixo `/api`; não existe prefixo `/v1`. Os nomes entre chaves representam IDs, exceto `{recurso}` e `{tipo}`, cujos valores permitidos estão indicados.

Envie `Accept: application/json`. Nas rotas protegidas, use `Authorization: Bearer <token>`. Para corpos JSON, use `Content-Type: application/json`; para uploads, use `multipart/form-data` e deixe o cliente gerar o boundary. Requisições GET usam parâmetros na URL, sem corpo de login.

A maioria das ações retorna `{"success":true,"message":"...","data":{},"errors":[]}`. Erros usam `{"success":false,"message":"...","data":null,"errors":{}}` (`errors` pode ser `[]`). Há diferenças entre os recursos:

- Contratos de estágio usam `EstagioResource`: objeto em `data`; listagens com `data`, `meta` e `links` no nível superior.
- Usuários também usam Resources; suas listagens têm `data`, `meta` e `links` no nível superior.
- Cadastros administrativos e documentos paginados têm registros em `data.data`.
- Frequências retornam o paginador em `data.frequencias` e o total em `data.horas_cumpridas`.
- Downloads retornam o arquivo; logout retorna `204`, sem corpo.

Listagens aceitam `page` e `per_page` (padrão 20, máximo 100), exceto o histórico documental, que usa 20 registros por página. Datas: `YYYY-MM-DD`; horários: `HH:mm`; valores monetários/horas aceitam até duas casas decimais.

| Código | Significado |
|---|---|
| 200 / 201 | Consulta ou atualização / criação |
| 204 | Logout concluído, sem corpo |
| 401 / 403 | Falta de autenticação / acesso negado por perfil, vínculo ou conta |
| 404 / 409 | Recurso não encontrado / conflito de integridade |
| 422 / 429 | Validação ou regra de negócio / limite de requisições |
| 500 | Erro interno; detalhes em `storage/logs/laravel.log` ou no canal de log configurado |

`X-Request-ID` identifica requisições. Logs de mutações registram rota, ator e resultado, sem corpo da requisição, senha ou token.

## Autenticação e diagnóstico

| Método | Endpoint | Acesso | Corpo / resultado |
|---|---|---|---|
| GET | `/api/status` | Público | Diagnóstico sem consultar o banco |
| POST | `/api/auth/login` | Público | `identifier`, `password`; retorna usuário em `data` e `token`, `token_type`, `expires_at` no nível superior |
| POST | `/api/auth/esqueci-senha` | Público | `email`; solicita recuperação, sem revelar se a conta existe |
| POST | `/api/auth/redefinir-senha` | Público | `email`, `token`, `password`, `password_confirmation` |
| GET | `/api/auth/me` | Autenticado e ativo | Dados da conta autenticada; para aluno, `formacao` e `progresso` acadêmico |
| POST | `/api/auth/logout` | Autenticado | Revoga o token atual; resposta 204 |

Exemplo de login no Postman: método POST, URL `http://127.0.0.1:8000/api/auth/login`, Body → raw → JSON:

```json
{
  "identifier": "diretor@ifnmg.edu.br",
  "password": "SUA_SENHA"
}
```

Copie `token` da resposta para Authorization → Bearer Token nas próximas requisições. Use credenciais existentes no seu banco. O login também aceita o campo legado `email`; prefira `identifier`, que aceita e-mail, matrícula, SIAPE ou CNPJ. Alunos usam domínio `aluno.ifnmg.edu.br`; professores e diretores, `ifnmg.edu.br`; empresas usam e-mail válido sem essa restrição institucional.

Login: cinco tentativas por minuto por identificador/IP e trinta por IP. Recuperação de senha: dez requisições por minuto por IP. API autenticada de negócio: 120 requisições por minuto por usuário. Redefinir senha exige pelo menos oito caracteres com letras e números e revoga os tokens anteriores. Configure o serviço de e-mail e o processamento de filas para entregar a recuperação.

## Usuários

| Método | Endpoint | Acesso / finalidade |
|---|---|---|
| GET | `/api/usuarios` | Diretor: listar usuários |
| POST | `/api/usuarios` | Diretor: criar usuário |
| GET | `/api/usuarios/{usuario}` | Diretor ou próprio usuário: consultar |
| PUT, PATCH | `/api/usuarios/{usuario}` | Diretor: atualizar |
| DELETE | `/api/usuarios/{usuario}` | Diretor: exclusão lógica; não pode excluir a própria conta |

Listagem: filtros `perfil`, `status`, `curso`, `busca`, além de paginação. Inclui registros excluídos logicamente.

Criação: `nome`, `email`, `password` (mínimo oito caracteres, letras e números), `perfil`. Perfis: `ALUNO`, `EMPRESA`, `PROFESSOR`, `DIRETOR`; status: `ativo` ou `inativo`. Campos opcionais: `cpf`, `matricula`, `siape`, `cnpj`, `status`, `titulacao`, `departamento`, `areaAtuacao`, `regimeTrabalho`, `telefone`, `maximoOrientandos`, `curso`. E-mail é normalizado para minúsculas; identificadores devem respeitar unicidade.

Atualização aceita campos parciais; não permite trocar o perfil existente nem desativar a própria conta. Alteração de senha, inativação e exclusão revogam tokens. Os campos e limites desses endpoints são definidos em `StoreUserRequest` e `UpdateUserRequest`.

## Cadastros administrativos

Todos exigem usuário ativo de perfil `DIRETOR`. `{recurso}` aceita exclusivamente `cursos`, `turmas`, `alunos`, `empresas`, `professores` ou `supervisores`.

| Método | Endpoint | Finalidade |
|---|---|---|
| GET | `/api/{recurso}` | Listagem paginada |
| POST | `/api/{recurso}` | Criar cadastro |
| GET | `/api/{recurso}/{id}` | Consultar cadastro por ID numérico |
| PATCH | `/api/{recurso}/{id}` | Atualização parcial |

Assim, por exemplo, cursos têm `GET /api/cursos`, `POST /api/cursos`, `GET /api/cursos/{id}` e `PATCH /api/cursos/{id}`. O mesmo conjunto existe para os outros cinco recursos; não há PUT nem DELETE para esses cadastros.

| Recurso | Campos da criação |
|---|---|
| `cursos` | `nome`, `carga_horaria_estagio`; `codigo` e `status` opcionais |
| `turmas` | `curso_id`, `nome`, `ano`, `semestre` (1/2); `turno`, `status` opcionais |
| `alunos` | `usuario_id` de perfil ALUNO, `turma_id`, `matricula`, `cpf` |
| `empresas` | `cnpj`, `razao_social`, `endereco_completo`, `representante_legal`; `status_convenio` opcional |
| `professores` | `usuario_id` de perfil PROFESSOR, `siape_matricula`, `departamento_area`, `max_orientados` |
| `supervisores` | `empresa_concedente_id`, `nome`, `cargo`, `formacao`, `telefone`, `email`; `usuario_id` de perfil EMPRESA opcional |

Cursos: `ativo` ou `inativo`; turmas: `ativa` ou `encerrada`. Convênio: `ATIVO`, `PENDENTE_ANALISE`, `AJUSTES_SOLICITADOS`, `EXPIRADO`, `REJEITADO`.

Nos cadastros de alunos e empresas, CPF e CNPJ têm dígitos verificadores validados e máscaras normalizadas. CPF tem 11 dígitos; CNPJ tem 14 caracteres, com suporte ao formato alfanumérico. A validação não consulta a situação cadastral na Receita.

Contas vinculadas devem estar ativas e com o perfil correspondente. Vínculos já definidos não podem ser trocados; é possível associar uma conta a um supervisor que ainda não tenha `usuario_id`. A conta do supervisor é necessária para criar contratos como empresa e assinar frequências. `carga_horaria_cumprida` não pode ser enviada no cadastro do aluno.

## Estágios e contratos (RN05)

| Método | Endpoint | Acesso / finalidade |
|---|---|---|
| GET | `/api/estagios` | Diretor vê todos; demais perfis veem seus vínculos |
| POST | `/api/estagios` | Diretor ou empresa vinculada: criar contrato com termo formalizado |
| GET | `/api/estagios/{estagio}` | Diretor ou participante vinculado: detalhes |
| PUT, PATCH | `/api/estagios/{estagio}` | Diretor: atualizar parâmetros contratuais |
| PATCH | `/api/estagios/{estagio}/status` | Direção: mudar estado ou homologar conclusão; aluno titular: solicitar `CONCLUIDO` |
| POST | `/api/estagios/{id}/cancelar-desvio-funcao` | Diretor ou orientador vinculado aplica a RN08 com `justificativa_pedagogica` |
| POST | `/api/estagios/{id}/encerrar` | Diretor encerra administrativamente com `motivo` |

Não existe DELETE de estágio. Para finalizar o vínculo, use a transição de status adequada.

Listagem aceita `curso_id`, `empresa_concedente_id`, `status`, `page`, `per_page`. Exemplo: `GET /api/estagios?status=EM_ANALISE&curso_id=1&per_page=20`. O detalhe inclui contrato, participantes, curso, apólice, plano, documentos e horas cumpridas/restantes.

### Criar contrato

Use Body → form-data no Postman. Todos os campos abaixo são obrigatórios, exceto `bolsa_auxilio`. IDs devem existir no banco e cumprir os vínculos exigidos.

| Campo | Formato / regra |
|---|---|
| `aluno_id` | ID do aluno |
| `empresa_concedente_id` | ID da empresa com convênio ativo |
| `supervisor_empresa_id` | ID do supervisor pertencente à empresa |
| `professor_orientador_id` | ID do orientador |
| `cargo` | Texto, até 255 caracteres |
| `data_inicio`, `data_termino` | `YYYY-MM-DD`; término igual ou posterior ao início |
| `modalidade` | `ORIENTADO` ou `SUPERVISIONADO_CAMPO` |
| `carga_horaria_diaria` | Número positivo, até 24 horas |
| `carga_horaria_semanal` | Número positivo, até 30 horas |
| `meta_horas_tce` | Teto total positivo previsto no TCE |
| `termo_formalizado` | Campo File: PDF de até 10 MiB |
| `bolsa_auxilio` | Opcional; valor não negativo |

Não envie `curso_id` nem `status`: o curso vem do vínculo acadêmico. Retorna 201 com estágio em `EM_ANALISE` e TCE privado em análise. Apresentar o PDF não aprova o documento nem verifica automaticamente suas assinaturas. A criação por candidatura aprovada ainda não está implementada.

A empresa só cria quando `supervisor_empresa_id` está associado ao usuário autenticado em `supervisores_empresa.usuario_id` e à empresa informada. Perfil EMPRESA sem esse vínculo não pode criar. Aluno, orientador, turma e curso precisam estar ativos.

### Atualizar e controlar horas

PUT/PATCH aceita campos parciais: `cargo`, `data_inicio`, `data_termino`, `carga_horaria_diaria`, `carga_horaria_semanal`, `meta_horas_tce`, `bolsa_auxilio`, `supervisor_empresa_id`. Não permite trocar aluno, empresa, orientador, curso, modalidade ou termo; status usa a rota própria. Estados finais bloqueiam atualização.

Rascunhos, contratos em análise e em andamento reservam capacidade em períodos sobrepostos, com datas inclusivas: aluno pode somar até 30h semanais; supervisor pode ter até dez alunos distintos. O limite de orientação também é verificado nas regras do estágio.

Frequências pendentes e assinadas reservam horas para os limites diário, semanal (segunda a domingo) e total do TCE. Apenas assinadas entram no progresso. Reduzir limites ou mudar datas deve respeitar frequências já existentes. Contratos antigos sem limites precisam ser regularizados pelo diretor antes de ativar, lançar ou assinar frequências; a atualização também preenche o curso ausente a partir do vínculo acadêmico.

### Estados

| Estado atual | Destinos permitidos |
|---|---|
| `RASCUNHO` | `EM_ANALISE`, `EM_ANDAMENTO`, `ENCERRADO` |
| `EM_ANALISE` | `EM_ANDAMENTO`, `ENCERRADO`, `CANCELADO_DESVIO_FUNCAO` |
| `EM_ANDAMENTO` | `CONCLUIDO`, `ENCERRADO`, `CANCELADO_DESVIO_FUNCAO` |
| `CONCLUIDO` | Sem mudança de estado; a Direção pode homologar a conclusão |
| `ENCERRADO`, `CANCELADO_DESVIO_FUNCAO` | Nenhum |

Para ativar, o estágio precisa de TCE e plano de atividades deferidos, vínculos válidos e período vigente. A conclusão, solicitada pelo aluno titular ou pela Direção, exige a meta de horas do TCE cumprida e os documentos finais deferidos. A homologação, exclusiva da Direção, verifica também a carga curricular do aluno e libera a certidão oficial. Veja [Certidão e TCE em PDF](../docs/documentos-oficiais-estagio.md).

### Reprovação pedagógica e encerramento administrativo

- `POST /api/estagios/{id}/cancelar-desvio-funcao` aplica a RN08 por desvio de função ou incompatibilidade com o PPC a um estágio submetido para análise pedagógica (`EM_ANALISE`) ou em `EM_ANDAMENTO`. O Diretor ou o Professor Orientador atribuído envia `justificativa_pedagogica`, com 20 a 2.000 caracteres. O novo estado é `CANCELADO_DESVIO_FUNCAO`. A transação registra também a notificação pendente. Após o commit, a notificação é encaminhada à fila configurada no SAGE. Se o enfileiramento falhar, o agendador tenta novamente a cada cinco minutos. Para reprocessar manualmente, use `php artisan estagios:reprocessar-notificacoes-cancelamento`. Mantenha o scheduler e o worker de fila ativos.
- `POST /api/estagios/{id}/encerrar` aceita `RASCUNHO`, `EM_ANALISE` e `EM_ANDAMENTO`. Somente o Diretor pode enviar o `motivo` formal obrigatório, de até 2.000 caracteres. O novo estado é `ENCERRADO`.

As duas operações registram estado anterior, novo estado, autor, justificativa e data em `historico_estagios`. O resultado das rotas `POST` é `200` com o estágio atualizado e `data.horas_curriculares`. Repetir uma solicitação válida para o mesmo estado preserva o primeiro registro e não cria outra notificação. Na rota `PATCH /api/estagios/{estagio}/status`, o aluno titular só pode solicitar `CONCLUIDO`; as demais transições são exclusivas da Direção. Para o cancelamento, o Diretor envia o parecer no campo `motivo`, com 20 a 2.000 caracteres.

### Permissões dos participantes

| Ação | Diretor | Aluno vinculado | Orientador vinculado | Supervisor vinculado (EMPRESA) |
|---|---|---|---|---|
| Consultar estágio/documentos/frequências | Sim | Sim | Sim | Sim |
| Criar contrato | Sim | Não | Não | Sim, para o próprio vínculo |
| Atualizar contrato / mudar status | Sim | Apenas concluir o próprio estágio | Não | Não |
| Cancelar por desvio de função (RN08) | Sim | Não | Sim | Não |
| Encerrar administrativamente | Sim | Não | Não | Não |
| Enviar documentos / lançar frequência / salvar complementos | Sim | Sim | Não | Não |
| Analisar documentos / aprovar relatório | Sim | Não | Sim | Não |
| Assinar frequência | Não | Não | Não | Sim |
| Registrar avaliação | Não | Autoavaliação | Não | Avaliação concedente |

Conhecer o ID não concede acesso. Documento e frequência devem pertencer ao estágio da URL. As regras de estado e validação continuam aplicáveis a cada perfil.

## Documentos

| Método | Endpoint | Corpo / resultado |
|---|---|---|
| POST | `/api/documentos` | Multipart: `tipo`, `arquivo` (PDF até 10 MiB), `estagio_id` (omita apenas para a ficha de matrícula do aluno); retorna 201 |
| PATCH | `/api/documentos/{documento}/analise` | `status`: `aprovado`, `correcao_solicitada` ou `rejeitado`; `motivo` obrigatório para correção ou rejeição (10 a 2.000 caracteres); `prazo_reenvio` opcional (`AAAA-MM-DD`) na correção |
| GET | `/api/documentos/{documento}/reenvio` | Retorna o parecer, o prazo (quando informado) e as opções de reenvio ao responsável |
| POST | `/api/documentos/{documento}/reenvio` | Multipart com o PDF corrigido; o controle gerado pelo SAGE dispensa anexo quando devolvido ao aluno |
| GET | `/api/estagios/{estagio}/documentos` | Metadados paginados, sem caminho de armazenamento |
| POST | `/api/estagios/{estagio}/documentos` | Multipart: `tipo` e `arquivo` PDF até 10 MiB; retorna 201 |
| PATCH | `/api/estagios/{estagio}/documentos/{documento}/analise` | Aceita também os nomes legados `DEFERIDO`, `NECESSITA_AJUSTES` e `observacoes` |
| GET | `/api/estagios/{estagio}/documentos/{documento}/historico` | Histórico de submissão/análise; `page`, 20 registros por página |
| GET | `/api/estagios/{estagio}/documentos/{documento}/download` | Download privado autorizado |

Tipos: `TCE`, `PLANO_ATIVIDADES`, `FICHA_MATRICULA`, `RELATORIO_PARCIAL`, `RELATORIO_FINAL`, `FOLHA_FREQUENCIA`.

Uma submissão direta entra em `EM_ANALISE` ou `AGUARDANDO_ORIENTADOR`, conforme a etapa. Documentos com etapas sequenciais continuam usando o catálogo e só passam à etapa seguinte prevista. Um documento em análise, deferido ou rejeitado definitivamente bloqueia outro do mesmo tipo no mesmo fluxo. Após devolução, só o dono/responsável atual pode reenviar o documento. Arquivos ficam em `storage/app/private/documentos`, sem URL pública.

A submissão, o reenvio e a decisão registram histórico e enfileiram a notificação no mesmo banco da transação. Rascunhos e pareceres intermediários não geram avisos de submissão ou aprovação final. Correções são enviadas somente à conta responsável pelo reenvio, sem cópias. O prazo informado aparece no aviso e na tela de reenvio. Falhas no transporte são tentadas novamente em 30, 60, 120 e 240 segundos e não revertem o documento. Os logs `documento.email` registram `documento_id`, `destinatario_id`, `template`, `status` e `tentativas`, sem expor o parecer. Jobs que esgotam as tentativas ficam em `failed_jobs`.

## Frequências

| Método | Endpoint | Corpo / resultado |
|---|---|---|
| GET | `/api/estagios/{estagio}/frequencias` | Listagem paginada e horas aprovadas |
| POST | `/api/estagios/{estagio}/frequencias` | `data`, `hora_entrada`, `hora_saida` |
| PUT | `/api/estagios/{estagio}/frequencias/{frequencia}` | Corrige lançamento não assinado: `data`, `hora_entrada`, `hora_saida` |
| POST | `/api/estagios/{estagio}/frequencias/{frequencia}/assinatura` | Supervisor vinculado assina; sem campos obrigatórios no corpo |

Lançamentos e assinaturas exigem estágio em andamento. Um registro por dia, dentro do período contratual, sem data futura. Saída deve ser posterior à entrada no mesmo dia. Horas são calculadas no servidor; não envie `horas_diarias` ou `assinado_supervisor`. Frequências assinadas não podem ser editadas. O modelo considera um intervalo contínuo por dia.

O saldo exigido pelo curso soma o diário assinado, as horas de presença em campo e as folhas de frequência mensais aprovadas. Estágios cancelados por desvio de função ficam fora desse cálculo. Nas rotas de orientação, `horas_curriculares` é o total válido do aluno, e `estagios[].horas_cumpridas` é o total registrado em cada vínculo. O cancelamento bloqueia novos lançamentos e aprovações de folhas mensais, sem apagar o histórico. Frequências pendentes continuam sem crédito. O campo legado `alunos.carga_horaria_cumprida` serve para compatibilidade. Valores antigos sem frequência precisam de reconciliação.

## Complementos, relatório e avaliações

| Método | Endpoint | Finalidade |
|---|---|---|
| PUT | `/api/estagios/{estagio}/complementos/{tipo}` | Criar ou atualizar complemento; diretor ou aluno vinculado |
| POST | `/api/estagios/{estagio}/relatorio/aprovacao` | Aprovar relatório; diretor ou orientador vinculado; sem campos obrigatórios no corpo |
| PUT | `/api/estagios/{estagio}/avaliacao` | Registrar avaliação do aluno ou supervisor vinculado |

`{tipo}` aceita apenas os quatro valores abaixo. Envie todos os campos obrigatórios do tipo, inclusive em atualização.

| Tipo | Campos |
|---|---|
| `apolice` | `numero_apolice`, `nome_seguradora` |
| `plano` | `objetivos`, `atividades_previstas`, `cronograma` |
| `salubridade` | `local_estagio`, `condicoes_higiene`, `possui_epi` (booleano); `riscos_ocupacionais` opcional |
| `relatorio` | `resumo_atividades`, `relacao_teoria_pratica`; `dificuldades` opcional |

Apólice, plano e salubridade são editáveis em `RASCUNHO` e `EM_ANALISE`. Relatório é editável antes de aprovado e antes da finalização. Não envie `aprovado` nem `parecer_orientador` ao salvar complemento. Aprovação exige relatório existente, ainda não aprovado, e estágio em andamento.

Avaliação exige estágio em andamento: aluno envia `auto_avaliacao`; supervisor envia `nota_desempenho` (0–10), `conceito_atitude` e `parecer_final`. O endpoint mantém uma avaliação por tipo (`estagiario` ou `concedente`).

## Outras rotas registradas

Estas rotas ficam fora do prefixo `/api`:

| Método | Endpoint | Finalidade |
|---|---|---|
| GET | `/` | Identificação do backend |
| GET | `/up` | Health check do Laravel |
| GET | `/sanctum/csrf-cookie` | Rota do Sanctum; não necessária no fluxo Bearer Token |
| POST | `/_boost/browser-logs` | Ferramenta de desenvolvimento Laravel Boost, quando instalada; não é endpoint de negócio |

Rotas GET também aceitam HEAD. Para conferir as rotas efetivamente registradas no seu ambiente, execute dentro de `backend`:

```bash
php artisan route:list --path=api
php artisan route:list
```

## Testes e integração contínua

```bash
composer test
```

Os testes usam SQLite em memória por padrão e armazenamento falso para uploads. Cobrem autenticação, autorização, fluxo completo, validações, integridade, histórico e restauração de backup SQLite. `phpunit.xml` força SQLite em memória. Para testar outro banco, ajuste a configuração de testes e use **exclusivamente um banco descartável**; `RefreshDatabase` recria tabelas.

O arquivo `backend-ci.yml` é uma proposta de workflow. Para ativá-lo, coloque-o em `.github/workflows/backend.yml` na raiz do repositório e confira a configuração do PHPUnit: a configuração atual força SQLite, inclusive quando outras variáveis de banco são fornecidas pelo workflow.

## Implantação

1. Configure o servidor com raiz pública em `backend/public`, HTTPS e PHP compatível com o lockfile. Mantenha `.env`, banco e armazenamento fora da raiz pública.
2. Configure `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, banco, `CORS_ALLOWED_ORIGINS`, `LOG_STACK=daily`, `LOG_LEVEL=info`. Gere `APP_KEY` apenas na primeira instalação e preserve-a em atualizações.
3. Faça backup e confira duplicidades nas relações individuais antes da nova migration. Ela interrompe se encontrar duplicatas, sem escolher arbitrariamente qual registro excluir.
4. Execute `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, `php artisan config:cache` e `php artisan route:cache` na versão preparada para implantação.
5. Crie o diretor interativamente, se ainda não existir. Não há necessidade de seed em produção.
6. Garanta escrita em `storage` e `bootstrap/cache`. Configure o scheduler com `php artisan schedule:run` a cada minuto. Agende em uma única instância ou use cache compartilhado/coordenação do ambiente.
7. Verifique `/up`, `/api/status`, login e um fluxo autorizado. Monitore erros 5xx, falhas de backup e espaço em disco.

Nenhum servidor, domínio, certificado, cron do sistema ou serviço externo é provisionado por estes arquivos. A implantação precisa das configurações do ambiente de destino. Não execute `migrate:fresh` no banco real.

## Backup e restauração

`php artisan sage:backup` cria ZIP privado em `storage/app/backups`, contendo dump do banco, PDFs e manifesto com SHA-256 do dump. Requer extensão PHP `zip`; SQLite usa `VACUUM INTO`; MySQL/MariaDB precisam de `mysqldump`/`mariadb-dump`; PostgreSQL precisa de `pg_dump`, com versão compatível com o servidor. Credenciais são passadas aos clientes por ambiente, não por argumentos de senha.

Com `BACKUP_ENABLED=true`, o scheduler executa diariamente às 02:00 de São Paulo, sem sobreposição. Backups não são excluídos automaticamente: defina retenção no ambiente, monitore espaço e copie para armazenamento externo com acesso restrito e criptografia. O ZIP local contém dados sensíveis e não é criptografado; não deve ser publicado. `APP_KEY` não vai no ZIP: mantenha cópia segura separada.

Restauração deve ser ensaiada em ambiente isolado: extraia o ZIP, compare o SHA-256 do dump com `manifest.json`, restaure `database.sqlite` ou importe `database.sql` no banco correspondente e restaure `documentos/` para o disco privado. Confirme dados e downloads antes de usar o backup em produção. Para uma recuperação com corte temporal estrito, pause escritas durante o backup; a cópia de banco e arquivos não é uma transação conjunta.

Referências: [Sanctum](https://laravel.com/docs/13.x/sanctum), [autorização](https://laravel.com/docs/13.x/authorization), [validação](https://laravel.com/docs/13.x/validation), [scheduler](https://laravel.com/docs/13.x/scheduling) e [implantação](https://laravel.com/docs/13.x/deployment).

## Factory e seeder de estágios

Para inserir somente os cinco contratos de demonstração, execute dentro de `backend`:

```bash
php artisan migrate
php artisan db:seed --class=EstagioSeeder
```

`DatabaseSeeder` chama `EstagioSeeder` após os seeders de usuários, alunos e orientadores. Para preparar uma base nova, use `php artisan db:seed`. Para uma base já populada, execute somente `php artisan db:seed --class=EstagioSeeder`.

O seeder de estágios usa os primeiros cinco alunos ativos com turma e curso ativos, os orientadores e as empresas já cadastrados. Não cria novas contas, alunos, cursos, turmas, empresas ou orientadores. Reutiliza um supervisor com conta EMPRESA ativa; se não houver, vincula a conta de demonstração `contato@techinovacoes.com.br` à empresa de demonstração criada pelo `DatabaseSeeder`, criando somente o cadastro de supervisor.

Cria contratos em `RASCUNHO`, com 4h diárias, 20h semanais, teto de 400h, duração de seis meses, apólice fictícia e plano. Não cria PDFs, frequências ou aprovações. Usa o serviço para validar os vínculos e limites; contratos inválidos são ignorados com aviso. Alunos que já possuem estágio são preservados sem novo contrato. As credenciais permanecem as dos seeders existentes (empresa de demonstração: `password123`; alunos criados por `AlunoFactory`: `password`).

Executa somente em `local`/`testing`. Reexecutar **EstagioSeeder** não duplica contratos; os seeders de alunos e professores podem adicionar registros quando executados novamente. Dados gerados pela versão anterior não são excluídos automaticamente.

Nos testes ou no Tinker (`php artisan tinker`):

```php
\App\Models\Estagio::factory()->create();
\App\Models\Estagio::factory()->trintaHoras()->create();
\App\Models\Estagio::factory()->count(3)->create();
```

A factory cria contratos em rascunho e deriva o curso do aluno e a empresa do supervisor. Ao fornecer IDs existentes ou sobrescrever atributos, mantenha os vínculos e limites coerentes: factories inserem diretamente no banco e não substituem as validações dos serviços/API.

O dashboard do aluno usa `GET /api/auth/me`: `formacao` contém matrícula, curso, turma e e-mail; `progresso.horas_cumpridas` soma frequências assinadas conforme as regras do aluno, e `progresso.meta_horas` é a carga exigida pelo curso (nula se não houver vínculo). No detalhe do contrato, a referência continua sendo `meta_horas_tce`.

### Referência da API

Abra `/api/documentation` no backend para consultar os métodos, parâmetros,
corpos de requisição e códigos de resposta. Para operações protegidas, use
**Authorize** e informe o token retornado por `POST /api/auth/login`.

A partir da pasta `backend`, atualize a especificação após alterar as rotas
ou os atributos OpenAPI em `app/Http/Docs`:

```bash
php artisan l5-swagger:generate
```

No fluxo de documentos do estágio, o catálogo lista os tipos e as permissões
do usuário. O modelo retorna os campos ou a minuta em PDF com `?pdf=1`.
O upload em `/documentos/arquivo` salva um rascunho. Envie a versão para
análise com `POST /documentos/{documento}/encaminhar`, no mesmo estágio.

## Perfil e ficha de matrícula do aluno

- `GET/PATCH /api/aluno/perfil` consulta e salva o portfólio usado nas candidaturas (foto, contato, resumo, habilidades e experiências).
- `GET/PATCH /api/aluno/ficha-matricula` consulta e salva os dados institucionais da ficha e retorna o `checklist` do painel. O progresso considera os dados de matrícula, o endereço residencial e a aprovação da ficha pela Direção. O PDF e o envio para análise continuam em `/api/aluno/ficha-matricula`.
- Os dados da ficha não são enviados à empresa. As candidaturas continuam vinculadas às vagas reais, por `POST /api/vagas/{vaga}/candidatar` (com currículo de acordo com a vaga).

## Dados de demonstração da empresa

Com `APP_ENV=local`, execute `php artisan migrate --seed` em um banco novo ou `php artisan db:seed` em um banco já migrado. O seed padrão local vincula a conta demo da Tech Inovações a sua concedente, prepara um convênio vigente e inclui quatro vagas e três candidaturas. Em uma instalação nova, o login é `contato@techinovacoes.com.br` com senha `password123`. A execução não redefine senhas existentes nem substitui cadastros que não pertençam ao cenário demo.
