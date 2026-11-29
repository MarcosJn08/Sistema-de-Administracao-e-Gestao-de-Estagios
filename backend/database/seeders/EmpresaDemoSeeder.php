<?php

namespace Database\Seeders;

use App\Enums\StatusConvenio;
use App\Enums\StatusCurso;
use App\Enums\StatusVaga;
use App\Models\Aluno;
use App\Models\Convenio;
use App\Models\Curso;
use App\Models\DocumentoEmpresa;
use App\Models\EmpresaConcedente;
use App\Models\User;
use App\Models\Vaga;
use App\Services\ArquivosEmpresaService;
use App\Services\ConvenioService;
use Database\Seeders\Support\CandidaturasDemo;
use Database\Seeders\Support\PdfDemo;
use Illuminate\Database\Seeder;
use RuntimeException;

class EmpresaDemoSeeder extends Seeder
{
    private const ORIGEM = 'empresa_demo';

    private const CNPJ = '11222333000181';

    private const EMAIL_TECH = 'contato@techinovacoes.com.br';

    private const EMAIL_DEMO = 'empresa.demo@example.com';

    public function run(ArquivosEmpresaService $arquivos, ConvenioService $convenios, CandidaturasDemo $candidaturas, ?int $turmaLocalId = null): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Os dados de demonstração da empresa só podem ser carregados em local/testing.');
        }

        $criouCenario = $arquivos->emTransacao(function (array &$gravados) use ($convenios, $candidaturas, $turmaLocalId): ?bool {
            $conta = $turmaLocalId === null
                ? $this->contaDemo(self::EMAIL_DEMO, 'empresa', bloquear: true)
                : User::query()->whereIn('email', [self::EMAIL_TECH, self::EMAIL_DEMO])->where('cnpj', self::CNPJ)
                    ->where('role', 'empresa')->lockForUpdate()->first();
            if ($conta === null || ($turmaLocalId !== null && ! $conta->canAuthenticate())) {
                return null;
            }
            if ($conta->cnpj !== self::CNPJ) {
                throw new RuntimeException('O CNPJ da conta empresa.demo@example.com não corresponde ao do AuthDemoSeeder.');
            }

            if ($empresa = $conta->empresaConcedente()->first()) {
                if ($empresa->convenio?->historico()->where('acao', 'cadastro')
                    ->where('dados->origem', self::ORIGEM)->exists()) {
                    return false;
                }

                if ($turmaLocalId !== null) {
                    return null;
                }
                throw new RuntimeException('A conta de demonstração já tem uma empresa vinculada fora deste cenário. Nenhum dado foi alterado. Para popular a triagem em uma vaga publicada dessa empresa, execute php artisan db:seed --class=CandidaturasEmpresaDemoSeeder.');
            }

            $legada = EmpresaConcedente::query()->where('cnpj', self::CNPJ)->lockForUpdate()->first();
            if ($legada !== null) {
                if ($turmaLocalId === null) {
                    throw new RuntimeException('O CNPJ de demonstração já pertence a outra empresa. Nenhum vínculo foi alterado.');
                }
                if (! $this->empresaLegadaDoSeeder($legada, $conta)) {
                    return null;
                }
            }

            $diretor = $turmaLocalId === null
                ? $this->contaDemo('diretor.demo@ifnmg.edu.br', 'diretor')
                : User::query()->whereIn('email', ['diretor@ifnmg.edu.br', 'diretor.demo@ifnmg.edu.br'])
                    ->where('role', 'diretor')->where('status', 'ativo')->first();
            if ($diretor === null || ! $diretor->canAuthenticate()) {
                return null;
            }
            $contaAluno = $turmaLocalId === null
                ? $this->contaDemo('aluno.demo@aluno.ifnmg.edu.br', 'aluno', bloquear: true)
                : $this->prepararAlunoLocal($turmaLocalId);
            if ($contaAluno === null) {
                return null;
            }
            $empresa = $this->criarEmpresa($conta, $diretor, $convenios, $gravados, $legada);
            $vaga = $this->criarVagas($empresa, $contaAluno);
            $candidaturas->criar($vaga, $contaAluno, $gravados);

            return true;
        });

        if ($criouCenario === null) {
            $this->command?->warn('Cenário de empresa ignorado: contas demo indisponíveis ou cadastro existente fora da demonstração. Nenhum vínculo foi alterado.');
        } else {
            $this->command?->info($criouCenario
                ? 'Cenário criado: empresa, convênio vigente, três documentos, quatro vagas e três candidaturas.'
                : 'O cenário de empresa já foi carregado. Seus dados foram preservados.');
        }
    }

    private function empresaLegadaDoSeeder(EmpresaConcedente $empresa, User $conta): bool
    {
        $convenio = $empresa->convenio;
        // A migration cria um convênio pendente vazio para empresas anteriores à feature.
        $semAnalise = $convenio === null || ($convenio->status === StatusConvenio::PENDENTE_ANALISE
            && $convenio->numero_processo === null
            && $convenio->data_inicio === null && $convenio->data_vencimento === null
            && $convenio->homologado_em === null && $convenio->homologado_por === null
            && ! $convenio->historico()->exists());

        return $conta->email === self::EMAIL_TECH
            && $empresa->user_id === null
            && $empresa->razao_social === 'Tech Inovações LTDA'
            && $empresa->representante_legal === 'Tech Inovações LTDA'
            && $empresa->endereco_completo === 'Av. Principal, 100 – Montes Claros/MG'
            && $empresa->status_convenio === StatusConvenio::ATIVO
            && $semAnalise
            && ! $empresa->documentosCadastro()->exists()
            && $empresa->supervisores()->where('usuario_id', $conta->id)->exists();
    }

    private function prepararAlunoLocal(int $turmaId): ?User
    {
        $email = 'aluno.empresa.local@aluno.ifnmg.edu.br';
        $matricula = '202699999990';
        $conta = User::withTrashed()->where(fn ($query) => $query->where('email', $email)->orWhere('matricula', $matricula))
            ->lockForUpdate()->first();
        if ($conta !== null && ($conta->trashed() || $conta->email !== $email || $conta->matricula !== $matricula
            || $conta->role !== 'aluno' || ! $conta->canAuthenticate())) {
            return null;
        }

        $conta ??= User::factory()->create([
            'name' => 'Aluno demonstração da empresa',
            'email' => $email,
            'matricula' => $matricula,
            'password' => 'password123',
        ]);
        $aluno = $conta->aluno()->first();
        if ($aluno !== null && $aluno->turma_id !== $turmaId) {
            return null;
        }
        if ($aluno === null) {
            Aluno::factory()->create(['usuario_id' => $conta->id, 'turma_id' => $turmaId]);
        }

        return $conta;
    }

    private function contaDemo(string $email, string $perfil, bool $bloquear = false): User
    {
        $consulta = User::query()->where('email', $email)->where('role', $perfil);
        $usuario = ($bloquear ? $consulta->lockForUpdate() : $consulta)->first();

        if ($usuario === null || ! $usuario->canAuthenticate()) {
            throw new RuntimeException("Conta de demonstração indisponível: {$email}. Execute php artisan db:seed --class=AuthDemoSeeder.");
        }

        return $usuario;
    }

    /** @param list<string> $gravados */
    private function criarEmpresa(User $conta, User $diretor, ConvenioService $convenios, array &$gravados, ?EmpresaConcedente $legada): EmpresaConcedente
    {
        $empresa = $legada ?? EmpresaConcedente::factory()->for($conta, 'user')->create([
            'razao_social' => 'SAGE Laboratório de Estágios Ltda. (Demonstração)',
            'nome_fantasia' => 'SAGE Empresa Demo',
            'ramo_atividade' => 'Desenvolvimento de software',
            'representante_legal' => 'Representante de demonstração',
            'cpf_representante' => '52998224725',
            'endereco_completo' => 'Rua de Demonstração, 100',
            'telefone' => '33999990000',
            'cidade' => 'Almenara',
            'estado' => 'MG',
            'cep' => '39900000',
        ]);
        if ($legada !== null) {
            $legada->user()->associate($conta)->save();
        }
        $convenio = $legada?->convenio ?? Convenio::factory()->create([
            'empresa_id' => $empresa->id,
            'numero_processo' => 'SAGE-DEMO-EMPRESA',
        ]);

        $ids = [];
        foreach (['contrato_social', 'certidao_receita', 'comprovante_endereco'] as $tipo) {
            $conteudo = PdfDemo::conteudo('Documento demonstrativo - '.str_replace('_', ' ', $tipo));
            $documento = DocumentoEmpresa::factory()->create([
                'empresa_id' => $empresa->id,
                'tipo' => $tipo,
                'path' => PdfDemo::gravar("documentos_empresa/{$empresa->id}", $conteudo, $gravados),
                'tamanho' => strlen($conteudo),
                'sha256' => hash('sha256', $conteudo),
            ]);
            $ids[] = $documento->id;
        }
        $convenios->registrar($convenio, $conta->id, 'cadastro', dados: ['origem' => self::ORIGEM, 'documentos' => $ids]);

        $hoje = Convenio::hoje();
        $convenio->update([
            'numero_processo' => 'SAGE-DEMO-EMPRESA',
            'status' => StatusConvenio::ATIVO,
            'data_inicio' => $hoje,
            'data_vencimento' => $hoje->addYearsNoOverflow(5),
            'homologado_por' => $diretor->id,
            'homologado_em' => now(),
        ]);
        $empresa->update(['status_convenio' => $convenio->status]);
        // Registra a homologação fictícia sem disparar a notificação do fluxo real.
        $convenios->registrar($convenio, $diretor->id, 'homologacao', StatusConvenio::PENDENTE_ANALISE, dados: [
            'data_inicio' => $convenio->data_inicio->toDateString(),
            'data_vencimento' => $convenio->data_vencimento->toDateString(),
        ]);

        return $empresa;
    }

    private function criarVagas(EmpresaConcedente $empresa, User $contaAluno): Vaga
    {
        $aluno = $contaAluno->aluno()->with('turma.curso')->first();
        $curso = $aluno?->turma->curso ?? $this->cursoDemo();
        if ($curso->status !== StatusCurso::ATIVO) {
            throw new RuntimeException('O curso do aluno de demonstração precisa estar ativo para publicar a vaga.');
        }

        $atributosVaga = ['empresa_id' => $empresa->id, 'curso_id' => $curso->id];
        $publicada = Vaga::factory()->comStatus(StatusVaga::ATIVA)->create([
            ...$atributosVaga,
            'titulo' => 'Estágio em Desenvolvimento Web (Demo)',
        ]);
        foreach ([
            'Estágio em Dados (Demo)' => StatusVaga::RASCUNHO,
            'Estágio em QA (Demo)' => StatusVaga::PAUSADA,
            'Estágio em Suporte (Demo)' => StatusVaga::ENCERRADA,
        ] as $titulo => $status) {
            Vaga::factory()->comStatus($status)->create([...$atributosVaga, 'titulo' => $titulo]);
        }

        return $publicada;
    }

    private function cursoDemo(): Curso
    {
        $nome = 'Sistemas de Informação (Demonstração SAGE)';
        $curso = Curso::query()->firstOrCreate(['codigo' => 'DEMO-SI'], [
            'nome' => $nome,
            'carga_horaria_estagio' => 400,
            'status' => StatusCurso::ATIVO,
        ]);
        if ($curso->nome !== $nome) {
            throw new RuntimeException('O código de curso DEMO-SI já pertence a outro curso.');
        }

        return $curso;
    }
}
