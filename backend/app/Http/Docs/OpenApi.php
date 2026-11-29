<?php

namespace App\Http\Docs;

use OpenApi\Attributes as OA;

#[OA\Info(
    version: '1.0.0',
    title: 'SAGE API',
    description: 'Sistema de Administração e Gestão de Estágios. Autenticação por Personal Access Token do Sanctum, não JWT. As URLs não possuem segmento de versão.'
)]
#[OA\Server(url: '/', description: 'Servidor que hospeda esta documentação')]
#[OA\Tag(name: 'Autenticação', description: 'Login, consulta da conta autenticada e revogação do token atual.')]
#[OA\Tag(name: 'Empresas', description: 'Cadastro externo e acompanhamento pela própria empresa.')]
#[OA\Tag(name: 'Convênios', description: 'Consulta, análise e renovação de convênios de estágio.')]
#[OA\Tag(name: 'Vagas da empresa', description: 'Rascunho, gestão e publicação de vagas da própria empresa.')]
#[OA\Tag(name: 'Vitrine de vagas', description: 'Consulta pública de vagas com inscrições abertas.')]
#[OA\Tag(name: 'Candidaturas', description: 'Inscrição do aluno e consulta ao próprio histórico.')]
#[OA\Tag(name: 'Triagem de candidatos', description: 'Consulta e avaliação de candidatos às vagas da própria empresa.')]
#[OA\Tag(name: 'Documentos oficiais', description: 'Emissão de certidão, TCE em PDF e validação pública por código.')]
#[OA\SecurityScheme(
    securityScheme: 'bearerAuth',
    type: 'http',
    description: 'Cole apenas o token retornado no login. O Swagger adiciona o prefixo Bearer. Não são necessários cookies ou CSRF.',
    scheme: 'bearer'
)]
class OpenApi {}
