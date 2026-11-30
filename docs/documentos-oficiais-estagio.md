# Certidão e TCE em PDF (RN02 e RN03)

No backend, instale as dependências com `composer install` e aplique `php artisan migrate`.
O PHP precisa de `xmlwriter` para gerar o QR Code em SVG. Configure `APP_URL` com a URL pública
da API, incluindo HTTPS em produção, **antes de emitir documentos**: essa URL fica gravada no PDF.
O banco e o disco privado `local` (onde ficam os PDFs emitidos) devem ser preservados no backup.

Para atualizar o Swagger, rode `php artisan l5-swagger:generate` em `backend/` e abra
`/api/documentation`. Os endpoints estão na seção **Documentos oficiais**. Use **Authorize**
com um token do Sanctum para testar os downloads; o validador não exige autenticação.

| Endpoint | Resultado |
| --- | --- |
| `GET /api/estagios/{id}/gerar-certidao-pdf` | Certidão após conclusão homologada. Acesso da Direção ou do discente titular. |
| `GET /api/estagios/{id}/gerar-tce-pdf` | Minuta com QR, ou PDF deferido arquivado, sem alteração dos bytes. Apenas para quem pode acessar o estágio. |
| `GET /api/estagios/{id}/gerar-tce-pdf?comprovante=1` | Para TCE deferido, baixa um comprovante separado com QR e SHA-256 do PDF original. |
| `GET /api/public/validar-documento/{hash}` | Consulta pública do registro de emissão e do SHA-256 do arquivo original. Uma minuta não é um documento oficial. |

O aluno pode finalizar o estágio após cumprir a meta de horas do TCE e ter os documentos finais aprovados.
Isso não libera a certidão oficial. No painel **Direção → Alunos → Detalhes do aluno**, selecione o estágio,
use **Homologar conclusão** e depois **Baixar certidão oficial (PDF)**. A Direção também pode concluir e homologar
em uma única ação se todos os requisitos estiverem satisfeitos. A homologação exige relatório aprovado e carga
curricular cumprida antes de registrar o ato e congelar as horas daquele estágio. Estágios legados já concluídos
podem ser homologados com o relatório aprovado no fluxo antigo. Sem a homologação, não emitem certidão.

O código impresso e o QR consultam o registro. Para confirmar que um arquivo não foi alterado, compare
o SHA-256 retornado pelo validador com o do PDF recebido. O carimbo eletrônico do SAGE não é uma
assinatura digital ICP-Brasil. O sistema não assina o TCE em nome das partes.
