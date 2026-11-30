<?php

namespace Database\Seeders;

use App\Enums\ModalidadeEstagio;
use App\Enums\StatusDocumento;
use App\Enums\StatusEstagio;
use App\Enums\TipoDocumento;
use App\Models\Aluno;
use App\Models\Candidatura;
use App\Models\Curso;
use App\Models\Documento;
use App\Models\EmpresaConcedente;
use App\Models\Estagio;
use App\Models\FrequenciaDiariaCampo;
use App\Models\ProfessorOrientador;
use App\Models\SupervisorEmpresa;
use App\Models\Turma;
use App\Models\User;
use App\Models\Vaga;
use App\Services\ArquivosEmpresaService;
use App\Services\EstagioService;
use App\Services\LandingPageService;
use Database\Seeders\Support\PdfDemo;
use Dompdf\Dompdf;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class ApresentacaoSeeder extends Seeder
{
    public const SENHA = 'password';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('O cenário de apresentação só pode ser carregado em local/testing.');
        }

        app(ArquivosEmpresaService::class)->emTransacao(function (array &$gravados): void {
            $diretor = $this->usuario('joaquim.neto@ifnmg.edu.br', 'Joaquim Neto', 'DIRETOR', ['siape' => '9100602']);
            $docente = $this->usuario('marcos.vinicius@ifnmg.edu.br', 'Marcos Vinícius', 'PROFESSOR', ['siape' => '9100601']);
            $professor = ProfessorOrientador::firstOrCreate(['usuario_id' => $docente->id], [
                'siape_matricula' => $docente->siape, 'departamento_area' => 'Ensino',
                'titulacao' => 'Mestre', 'telefone' => '33999990005',
                'area_atuacao' => 'Supervisão e orientação de estágio', 'regime_trabalho' => 'Dedicação exclusiva',
                'max_orientados' => 10,
            ]);
            $turmaSi = $this->turma('APRES-SI', 'Sistemas de Informação — Apresentação', 'orientado');
            $turmaEnf = $this->turma('APRES-ENF', 'Técnico em Enfermagem — Apresentação', 'supervisionado_campo');
            $empresa = EmpresaConcedente::firstOrCreate(['cnpj' => '11444777000161'], [
                'razao_social' => 'Centro de Tecnologia e Saúde — Apresentação', 'tipo' => 'juridica',
                'endereco_completo' => 'Rua da Apresentação, 100', 'numero' => '100', 'bairro' => 'Centro',
                'cidade' => 'Almenara', 'uf' => 'MG', 'estado' => 'MG', 'cep' => '39900000',
                'representante_legal' => 'Representante da apresentação', 'telefone' => '3337211000',
                'email' => 'supervisao@apresentacao.example.com', 'status_convenio' => 'ATIVO',
            ]);
            $empresa->convenio()->firstOrCreate([], [
                'numero_processo' => 'APRESENTACAO-001', 'status' => 'ATIVO',
                'data_inicio' => today('America/Sao_Paulo')->subYear(),
                'data_vencimento' => today('America/Sao_Paulo')->addYears(4),
                'homologado_por' => $diretor->id, 'homologado_em' => now(),
            ]);
            $supervisor = SupervisorEmpresa::firstOrCreate([
                'empresa_concedente_id' => $empresa->id, 'email' => 'supervisao@apresentacao.example.com',
            ], [
                'nome' => 'Supervisor da apresentação', 'cargo' => 'Supervisor de estágio',
                'formacao' => 'Profissional responsável pelo campo de estágio', 'telefone' => '3337211000',
            ]);
            $vaga = $this->vaga($empresa, $supervisor, $turmaSi->curso_id);

            foreach (['trs', 'kvr', 'grv', 'mjrs'] as $indice => $login) {
                $turma = $login === 'grv' ? $turmaEnf : $turmaSi;
                $usuario = $this->usuario("{$login}@aluno.ifnmg.edu.br", strtoupper($login), 'ALUNO', [
                    'matricula' => 'APRES000'.($indice + 1), 'cpf' => $this->cpf('94010000'.($indice + 1)),
                ]);
                $aluno = Aluno::firstOrCreate(['usuario_id' => $usuario->id], [
                    'turma_id' => $turma->id, 'matricula' => $usuario->matricula, 'cpf' => $usuario->cpf,
                    'curso_nome' => $turma->curso->nome, 'telefone' => '3399999000'.($indice + 1),
                    'dados_perfil' => [
                        'naturalidade' => 'Almenara', 'uf_naturalidade' => 'MG', 'data_nascimento' => '2003-05-15',
                        'filiacao' => 'Responsáveis do estudante', 'estado_civil' => 'Solteiro(a)', 'sexo' => 'Não informado',
                        'identidade' => '2000000'.($indice + 1), 'orgao_expedidor' => 'SSP/MG',
                        'serie_modulo_periodo' => '6', 'turno' => 'Noturno', 'tipo_curso' => $login === 'grv' ? 'Técnico' : 'Superior',
                        'logradouro' => 'Rua da Apresentação', 'numero' => '100', 'bairro' => 'Centro',
                        'cidade' => 'Almenara', 'uf' => 'MG', 'cep' => '39900-000',
                    ],
                ]);
                $usuario->perfilAluno()->firstOrCreate([], [
                    'telefone' => $aluno->telefone, 'endereco' => 'Rua da Apresentação, 100, Centro, Almenara/MG',
                    'cep' => '39900-000', 'resumo' => 'Estudante em formação, com interesse em aplicar conhecimentos em estágio.',
                    'habilidades' => ['Comunicação', 'Trabalho em equipe'],
                    'experiencia' => 'Projetos acadêmicos e atividades práticas supervisionadas.',
                ]);
                $this->documento($aluno, null, TipoDocumento::FICHA_MATRICULA,
                    $login === 'trs' ? StatusDocumento::EM_ANALISE : StatusDocumento::DEFERIDO, $diretor, $gravados);
                if ($login === 'trs') {
                    continue;
                }
                $estagio = $this->estagio($aluno, $empresa, $supervisor, $professor, $vaga, $login);
                if (! $estagio->wasRecentlyCreated) {
                    continue;
                }
                $tipos = $login === 'mjrs'
                    ? [TipoDocumento::TCE, TipoDocumento::PLANO_ATIVIDADES, TipoDocumento::RELATORIO_ESTAGIO,
                        TipoDocumento::AVALIACAO_ALUNO, TipoDocumento::AVALIACAO_EMPRESA, TipoDocumento::CONTROLE_FREQUENCIA]
                    : [TipoDocumento::TCE, TipoDocumento::PLANO_ATIVIDADES];
                foreach ($tipos as $tipo) {
                    $this->documento($aluno, $estagio, $tipo,
                        $login === 'kvr' ? StatusDocumento::AGUARDANDO_ORIENTADOR : StatusDocumento::DEFERIDO,
                        $diretor, $gravados);
                }
                if ($login !== 'kvr') {
                    $this->frequencias($estagio, $professor, $login === 'mjrs' ? 400 : 72);
                    app(EstagioService::class)->transicionar($estagio, StatusEstagio::EM_ANDAMENTO, $diretor, null);
                }
            }
        });
        app(LandingPageService::class)->invalidarCache();
        $this->command?->info('Apresentação preparada. Seis contas ativas com senha password; cenários existentes preservados.');
    }

    private function usuario(string $email, string $nome, string $perfil, array $dados = []): User
    {
        $usuario = User::withTrashed()->firstOrNew(['email' => $email]);
        if ($usuario->exists && ! $usuario->temPerfil($perfil)) {
            throw new RuntimeException("A conta {$email} já existe com outro perfil. Nenhum dado foi alterado.");
        }
        if (! $usuario->exists) {
            $usuario->fill(['nome' => $nome, 'perfil' => $perfil, ...$dados]);
        }
        if (! Hash::check(self::SENHA, $usuario->password ?? '')) {
            $usuario->password = self::SENHA;
        }
        $usuario->status = 'ativo';
        $usuario->save();
        if ($usuario->trashed()) {
            $usuario->restore();
        }

        return $usuario;
    }

    private function turma(string $codigo, string $nome, string $modalidade): Turma
    {
        $curso = Curso::firstOrCreate(['codigo' => $codigo], [
            'nome' => $nome, 'carga_horaria_estagio' => 400, 'horas_minimas_estagio' => 400,
            'modalidade' => $modalidade === 'orientado' ? 'superior' : 'tecnico',
            'modalidade_estagio' => $modalidade, 'status' => 'ativo',
        ]);

        return Turma::firstOrCreate(['curso_id' => $curso->id, 'nome' => 'Turma de apresentação'], [
            'ano' => (int) today('America/Sao_Paulo')->year, 'semestre' => 2, 'turno' => 'noturno', 'status' => 'ativa',
        ]);
    }

    private function vaga(EmpresaConcedente $empresa, SupervisorEmpresa $supervisor, int $cursoId): Vaga
    {
        return Vaga::firstOrCreate(['empresa_id' => $empresa->id, 'titulo' => 'Estágio em Desenvolvimento de Sistemas — Apresentação'], [
            'curso_id' => $cursoId, 'area' => 'Tecnologia da Informação', 'modalidade' => 'presencial',
            'tipo_estagio' => 'obrigatorio', 'localizacao' => 'Almenara - MG', 'bolsa' => 900,
            'carga_horaria_semanal' => 20, 'horario' => '08h às 12h', 'quantidade' => 5,
            'descricao' => 'Desenvolvimento, testes e documentação de sistemas sob supervisão.',
            'requisitos' => ['Comunicação', 'Trabalho em equipe'], 'beneficios' => ['Auxílio-transporte'],
            'status' => 'ativa', 'data_publicacao' => now(), 'supervisor_empresa_id' => $supervisor->id,
            'data_inicio_prevista' => today('America/Sao_Paulo')->addWeek(),
            'data_termino_prevista' => today('America/Sao_Paulo')->addMonths(7),
            'carga_horaria_diaria' => 4, 'meta_horas_tce' => 400, 'modalidade_estagio' => 'ORIENTADO',
            'atividades_principais' => 'Implementação de funcionalidades, testes e documentação.',
            'numero_apolice' => 'APRES-001', 'nome_seguradora' => 'Seguradora da apresentação',
        ]);
    }

    private function estagio(Aluno $aluno, EmpresaConcedente $empresa, SupervisorEmpresa $supervisor,
        ProfessorOrientador $professor, Vaga $vaga, string $login): Estagio
    {
        $existente = Estagio::where('aluno_id', $aluno->id)->first();
        if ($existente) {
            return $existente;
        }
        $campo = $login === 'grv';
        $candidatura = $campo ? null : Candidatura::firstOrCreate(['aluno_id' => $aluno->id, 'vaga_id' => $vaga->id], [
            'status' => 'aprovado', 'data_candidatura' => now()->subMonths(9),
            'carta_apresentacao' => 'Tenho interesse em aplicar meus conhecimentos em desenvolvimento de sistemas.',
            'habilidades' => ['Comunicação', 'Trabalho em equipe'],
        ]);
        $estagio = app(EstagioService::class)->criar([
            'aluno_id' => $aluno->id, 'empresa_concedente_id' => $empresa->id,
            'supervisor_empresa_id' => $supervisor->id, 'professor_orientador_id' => $professor->id,
            'candidatura_id' => $candidatura?->id, 'modalidade' => $campo ? ModalidadeEstagio::SUPERVISIONADO_CAMPO : ModalidadeEstagio::ORIENTADO,
            'cargo' => $campo ? 'Estagiário em Enfermagem' : 'Estagiário em Desenvolvimento de Sistemas',
            'data_inicio' => today('America/Sao_Paulo')->subMonths(8),
            'data_termino' => today('America/Sao_Paulo')->addMonths(4),
            'carga_horaria_diaria' => $campo ? 6 : 4, 'carga_horaria_semanal' => $campo ? 30 : 20,
            'meta_horas_tce' => 400, 'bolsa_auxilio' => $campo ? 0 : 900,
        ]);
        $estagio->apolice()->create(['numero_apolice' => "APRES-{$aluno->id}", 'nome_seguradora' => 'Seguradora da apresentação']);
        $estagio->plano()->create([
            'objetivos' => 'Aplicar conhecimentos acadêmicos em atividades profissionais supervisionadas.',
            'atividades_previstas' => $campo ? 'Práticas de enfermagem sob supervisão.' : 'Desenvolvimento, testes e documentação de sistemas.',
            'cronograma' => 'Atividades práticas semanais e acompanhamento do orientador.',
        ]);
        if ($login === 'kvr') {
            app(EstagioService::class)->transicionar($estagio, StatusEstagio::EM_ANALISE, $aluno->usuario, null);
        }

        return $estagio;
    }

    private function documento(Aluno $aluno, ?Estagio $estagio, TipoDocumento $tipo,
        StatusDocumento $status, User $diretor, array &$gravados): void
    {
        if (Documento::where('aluno_id', $aluno->id)->where('estagio_id', $estagio?->id)->where('tipo', $tipo)->exists()) {
            return;
        }
        $pdf = new Dompdf(['defaultFont' => 'DejaVu Sans']);
        $titulo = str_replace('_', ' ', $tipo->value);
        $pdf->loadHtml('<html><meta charset="UTF-8"><body style="font-family: DejaVu Sans; font-size: 12px">'
            .'<h2>IFNMG — Campus Almenara</h2><h3>'.e($titulo).'</h3>'
            .'<p>Estudante: '.e($aluno->usuario->nome).' — Matrícula: '.e($aluno->matricula).'</p>'
            .'<p>Curso: '.e($aluno->curso_nome).'</p><p>Documento de demonstração para apresentação do sistema.</p>'
            .'<p>Atividades e acompanhamento conforme o plano de estágio.</p>'
            .'<div style="margin-top: 100px"><p>Estudante: /sigaluno/</p><p>Empresa: /sigempresa/</p><p>IFNMG: /sigifnmg/</p></div></body></html>');
        $pdf->render();
        $conteudo = $pdf->output();
        $path = PdfDemo::gravar('documentos/apresentacao', $conteudo, $gravados);
        $documento = new Documento;
        $documento->forceFill([
            'aluno_id' => $aluno->id, 'estagio_id' => $estagio?->id, 'tipo' => $tipo, 'status' => $status,
            'arquivo_path' => $path, 'arquivo_nome' => strtolower($tipo->value).'.pdf',
            'arquivo_mime' => 'application/pdf', 'arquivo_tamanho' => strlen($conteudo),
            'enviado_por' => $aluno->usuario_id, 'etapa' => $status === StatusDocumento::AGUARDANDO_ORIENTADOR ? 'orientador' : 'direcao',
            'analisado_por' => $status === StatusDocumento::DEFERIDO ? $diretor->id : null,
            'analisado_em' => $status === StatusDocumento::DEFERIDO ? now() : null,
            'secretaria' => $tipo === TipoDocumento::FICHA_MATRICULA && $status === StatusDocumento::DEFERIDO
                ? ['situacao' => 'MATRICULADO', 'data' => today('America/Sao_Paulo')->toDateString()] : null,
        ])->save();
        DB::table('historico_documentos')->insert([
            'documento_id' => $documento->id, 'usuario_id' => $status === StatusDocumento::DEFERIDO ? $diretor->id : $aluno->usuario_id,
            'status' => $status->value, 'observacoes' => null, 'created_at' => now(),
        ]);
    }

    private function frequencias(Estagio $estagio, ProfessorOrientador $professor, int $total): void
    {
        $data = $estagio->data_inicio->copy();
        $diaria = (int) $estagio->carga_horaria_diaria;
        while ($total > 0) {
            if (! $data->isWeekend()) {
                $horas = min($total, $diaria);
                if ($estagio->modalidade === ModalidadeEstagio::SUPERVISIONADO_CAMPO) {
                    FrequenciaDiariaCampo::create([
                        'estagio_id' => $estagio->id, 'aluno_id' => $estagio->aluno_id, 'professor_id' => $professor->id,
                        'data' => $data->toDateString(), 'presente' => true, 'horas_cumpridas' => $horas,
                    ]);
                } else {
                    $estagio->frequencias()->create([
                        'data' => $data->toDateString(), 'hora_entrada' => '08:00', 'hora_saida' => '12:00',
                        'horas_diarias' => $horas, 'assinado_supervisor' => true,
                    ]);
                }
                $total -= $horas;
            }
            $data->addDay();
        }
    }

    private function cpf(string $base): string
    {
        for ($tamanho = 9; $tamanho <= 10; $tamanho++) {
            $soma = 0;
            for ($i = 0; $i < $tamanho; $i++) {
                $soma += (int) $base[$i] * ($tamanho + 1 - $i);
            }
            $digito = 11 - ($soma % 11);
            $base .= $digito >= 10 ? '0' : (string) $digito;
        }

        return $base;
    }
}
