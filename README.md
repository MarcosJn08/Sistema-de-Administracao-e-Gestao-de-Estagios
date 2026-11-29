# SAGE - Sistema de Administração e Gestão de Estágios

Sistema integrado para gestão, acompanhamento e conformidade de estágios curriculares e extracurriculares do **IFNMG (Instituto Federal do Norte de Minas Gerais)**. A plataforma atende aos fluxos de Alunos, Professores Orientadores, Empresas Concedentes e Direção Acadêmica.

Veja também o [guia de Empresa, convênios, vagas e candidaturas](docs/feature-empresa-backend.md) para gerar o Swagger e rodar os seeders e testes.

---

## Sumário

- [Visão Geral da Arquitetura](#visão-geral-da-arquitetura)
- [Pré-requisitos do Ambiente](#pré-requisitos-do-ambiente)
- [Instalação das Linguagens e Ferramentas (PHP, Node, Mailpit)](#instalação-das-linguagens-e-ferramentas-php-node-mailpit)
  - [1. Instalação do PHP e Extensões](#1-instalação-do-php-e-extensões)
  - [2. Instalação do Composer](#2-instalação-do-composer)
  - [3. Instalação do Node.js e npm](#3-instalação-do-nodejs-e-npm)
  - [4. Instalação do Mailpit](#4-instalação-do-mailpit)
- [Passo a Passo: Backend (Laravel)](#passo-a-passo-backend-laravel)
- [Passo a Passo: Frontend (React + Vite)](#passo-a-passo-frontend-react--vite)
- [Como Rodar o Mailpit (Servidor Local de E-mails)](#como-rodar-o-mailpit-servidor-local-de-e-mails)
- [Como Acessar o Sistema e Contas de Teste](#como-acessar-o-sistema-e-contas-de-teste)
- [Testes Automatizados](#testes-automatizados)
- [Tabela Resumo de Comandos](#tabela-resumo-de-comandos)

---

## Visão Geral da Arquitetura

O projeto é estruturado em duas partes:

```text
Sistema-de-Administracao-e-Gestao-de-Estagios/
├── backend/    # API REST em Laravel (PHP) com autenticação Sanctum por Bearer token
├── frontend/   # Interface SPA em React + Vite + Bootstrap
└── README.md   # Guia de instalação e documentação
```

---

## Pré-requisitos do Ambiente

- **PHP 8.2 ou superior** (com extensões `pdo_mysql`, `mbstring`, `openssl`, `curl`, `dom`, `zip`, `fileinfo`, `gd`)
- **Composer 2.x**
- **Node.js (18.x ou 20.x LTS)** e **npm**
- **MySQL 8.0+** ou **MariaDB 10.4+**
- **Mailpit** (captura e visualização de e-mails em desenvolvimento)
- **Git**

---

## Instalação das Linguagens e Ferramentas (PHP, Node, Mailpit)

### 1. Instalação do PHP e Extensões

#### No Linux (Ubuntu / Debian):
Para garantir a versão correta do PHP (8.2 ou superior) com todas as extensões necessárias:

```bash
# 1. Atualizar lista de pacotes e instalar dependências básicas
sudo apt update && sudo apt install -y software-properties-common ca-certificates lsb-release apt-transport-https

# 2. Adicionar o repositório oficial do PHP (Ondřej Surý)
sudo add-apt-repository ppa:ondrej/php -y
sudo apt update

# 3. Instalar o PHP e todas as extensões exigidas pelo Laravel e SAGE
sudo apt install -y php8.3 php8.3-cli php8.3-common php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-gd php8.3-intl php8.3-bcmath
```
* **Para que serve**: Instala o interpretador do PHP 8.3 e os módulos necessários para conexão com banco de dados MySQL (`pdo_mysql`), manipulação de strings (`mbstring`), geração de PDFs (`gd`, `xml`) e comunicação HTTP (`curl`).

#### No Windows:
- Recomendado: Utilize o [WSL2 (Ubuntu)](https://learn.microsoft.com/windows/wsl/install) executando os comandos acima, ou instale o [Laravel Herd](https://herd.laravel.com/) que já instala PHP e Composer automaticamente.

#### No macOS:
```bash
brew install php
```

---

### 2. Instalação do Composer

O Composer é o gerenciador de dependências de pacotes PHP.

```bash
# Baixar o instalador oficial e registrar no diretório global do sistema
php -r "copy('https://getcomposer.org/installer', 'composer-setup.php');"
sudo php composer-setup.php --install-dir=/usr/local/bin --filename=composer
php -r "unlink('composer-setup.php');"

# Verificar instalação
composer --version
```
* **Para que serve**: Permite gerenciar, baixar e atualizar pacotes do ecossistema PHP/Laravel através do comando `composer install`.

---

### 3. Instalação do Node.js e npm

#### No Linux (Ubuntu / Debian):
```bash
# Adicionar repositório oficial do NodeSource (Node.js 20 LTS)
curl -fsSL https://deb.nodesource.com/setup_20.x | sudo -E bash -

# Instalar Node.js e o gerenciador de pacotes npm
sudo apt install -y nodejs

# Verificar instalações
node -v
npm -v
```
* **Para que serve**: O Node.js executa o ferramental de compilação do frontend e o `npm` instala as bibliotecas JavaScript e React do projeto.

#### No Windows / macOS:
- Baixe o instalador oficial LTS em [nodejs.org](https://nodejs.org/) ou via Homebrew no Mac (`brew install node`).

---

### 4. Instalação do Mailpit

O **Mailpit** é um servidor SMTP leve de testes que captura e-mails localmente e fornece uma interface Web para visualizá-los.

#### No Linux (Instalação direta via script oficial):
```bash
sudo bash < <(curl -sL https://raw.githubusercontent.com/axllent/mailpit/develop/install.sh)
```
* **Para que serve**: Baixa o binário compilado do Mailpit e o instala diretamente em `/usr/local/bin/mailpit`.

#### No Windows (via Winget ou Scoop):
```powershell
winget install axllent.mailpit
```

#### No macOS (via Homebrew):
```bash
brew install mailpit
```

#### Alternativa via Docker (em qualquer sistema operacional):
```bash
docker run -d --name mailpit -p 1025:1025 -p 8025:8025 axllent/mailpit
```

---

## Passo a Passo: Backend (Laravel)

Abra o terminal e siga os comandos na pasta `backend/`:

### 1. Entrar na pasta do backend
```bash
cd backend
```
> **Para que serve**: Navega até a pasta que contém o código da API Laravel.

### 2. Instalar as dependências do PHP
```bash
composer install
```
> **Para que serve**: Lê o arquivo `composer.json` e baixa todas as bibliotecas PHP para a pasta `vendor/` (Laravel, Dompdf, Sanctum, etc.).

### 3. Criar o arquivo `.env`
```bash
cp .env.example .env
```
> **Para que serve**: Cria o arquivo de configuração local com as variáveis de ambiente necessárias.

### 4. Configurar o banco de dados no `.env`
Abra o arquivo `backend/.env` e ajuste as credenciais do seu MySQL local:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sage
DB_USERNAME=seu_usuario_mysql
DB_PASSWORD=sua_senha_mysql
```

> **Nota**: Crie o banco de dados no MySQL caso ainda não exista:
> ```sql
> CREATE DATABASE sage CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
> ```

### 5. Gerar a chave da aplicação
```bash
php artisan key:generate
```
> **Para que serve**: Gera a chave criptográfica única `APP_KEY` no arquivo `.env`, fundamental para criptografar tokens de sessão e senhas.

### 6. Criar o link simbólico de arquivos
```bash
php artisan storage:link
```
> **Para que serve**: Cria o atalho de `public/storage` para `storage/app/public`, permitindo download e visualização de documentos anexados.

### 7. Executar as migrações e popular o banco com os seeders
```bash
php artisan migrate:fresh --seed
```
> **Para que serve**: Limpa o banco de dados, recria todas as tabelas e executa os *seeders* que criam os cursos, turmas, alunos, empresas, professores orientadores e estágios de demonstração.

### 8. Iniciar o servidor da API
```bash
php artisan serve
```
> **Para que serve**: Inicia o servidor HTTP da API do backend.
> 🌐 **URL da API**: `http://127.0.0.1:8000`

---

## Passo a Passo: Frontend (React + Vite)

Abra **outro terminal** e siga os comandos na pasta `frontend/`:

### 1. Entrar na pasta do frontend
```bash
cd frontend
```
> **Para que serve**: Navega até o diretório do código da interface do usuário.

### 2. Instalar as dependências do projeto (npm i)
```bash
npm i
```
*(ou `npm install`)*
> **Para que serve**: Lê o `package.json` e baixa todas as dependências do React, Vite, Bootstrap, Lucide Icons e Axios para a pasta `node_modules/`.

### 3. Iniciar o servidor de desenvolvimento
```bash
npm run dev
```
> **Para que serve**: Inicia o servidor local do Vite com Hot Reload em tempo real.
> 🌐 **URL de Acesso ao Sistema**: `http://localhost:5173`

### 4. Compilar para produção (opcional)
```bash
npm run build
```
> **Para que serve**: Realiza a verificação de tipos e compila todos os componentes React em arquivos estáticos minificados na pasta `frontend/dist/`.

---

## Como Rodar o Mailpit (Servidor Local de E-mails)

Para testar envio e recuperação de senhas ou notificações:

### 1. Iniciar o Mailpit
Abra um terminal e execute:
```bash
mailpit
```
> **Para que serve**: Sobe o serviço SMTP na porta `1025` (para receber os e-mails do Laravel) e o painel Web na porta `8025`.

### 2. Configurar o `.env` do backend
No arquivo `backend/.env`, garanta que as variáveis de e-mail apontem para o Mailpit:

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=null
MAIL_HOST=127.0.0.1
MAIL_PORT=1025
MAIL_USERNAME=null
MAIL_PASSWORD=null
MAIL_FROM_ADDRESS="sage@almenara.ifnmg.edu.br"
MAIL_FROM_NAME="SAGE - IFNMG"
```

### 3. Visualizar os e-mails
Acesse no navegador:
🌐 **Painel Web do Mailpit**: `http://localhost:8025`

---

## Como Acessar o Sistema e Contas de Teste

Com o backend (`php artisan serve`) e o frontend (`npm run dev`) rodando, acesse:

👉 **Acesso direto ao login**: **`http://localhost:5173/sage/login`**

### Tabela de Credenciais dos Usuários

| Perfil | E-mail de Demonstração | Senha | Descrição |
|---|---|---|---|
| **Diretor Geral** | `diretor@ifnmg.edu.br` | `password123` | Acesso administrativo completo a alunos, empresas, convênios e relatórios |
| **Empresa (Demo)** | `contato@techinovacoes.com.br` | `password123` | Concedente de estágio padrão cadastrada no seeder |
| **Demais Usuários** | *(e-mails criados pelos seeders)* | `password` | **Todos** os alunos, professores orientadores e empresas secundárias têm a senha `password` |

### Como listar todos os e-mails gerados no banco
Para ver a lista de e-mails de alunos e professores criados no seu banco após o `migrate:fresh --seed`, execute na pasta `backend`:

```bash
php artisan tinker --execute="App\Models\User::all(['id', 'name', 'email', 'role'])->each(fn(\$u) => dump(\$u->toArray()));"
```

---

## Testes Automatizados

### Rodar testes do Backend (PHPUnit)
Na pasta `backend/`:
```bash
php artisan test
```
> **Para que serve**: Executa a bateria de 180+ testes automatizados cobrindo rotas, autenticação, controle de horas, frequência de campo e regras de negócio.

### Validar Build do Frontend
Na pasta `frontend/`:
```bash
npm run build
```
> **Para que serve**: Valida se não há erros de JSX/TypeScript ou problemas de compilação nos componentes.

---

## Tabela Resumo de Comandos

| Comando | Onde Executar | O que faz |
|---|---|---|
| `composer install` | `backend/` | Instala dependências PHP |
| `npm i` | `frontend/` | Instala dependências JavaScript/React |
| `php artisan migrate:fresh --seed` | `backend/` | Zera e repopula o banco de dados com dados de teste |
| `php artisan serve` | `backend/` | Inicia o servidor da API (`http://127.0.0.1:8000`) |
| `npm run dev` | `frontend/` | Inicia o frontend em desenvolvimento (`http://localhost:5173`) |
| `mailpit` | Qualquer terminal | Inicia o servidor local de e-mails (`http://localhost:8025`) |
| `php artisan test` | `backend/` | Roda toda a suíte de testes do backend |
| `php artisan optimize:clear` | `backend/` | Limpa todos os caches do Laravel |
| `php artisan tinker` | `backend/` | Abre console interativo do PHP/Laravel |
