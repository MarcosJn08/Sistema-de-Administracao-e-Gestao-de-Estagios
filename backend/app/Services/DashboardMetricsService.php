<?php

namespace App\Services;

use App\Enums\StatusCandidatura;
use App\Enums\StatusConvenio;
use App\Enums\StatusDocumento;
use App\Enums\StatusEstagio;
use App\Enums\StatusVaga;
use App\Models\Aluno;
use App\Models\Candidatura;
use App\Models\Convenio;
use App\Models\Documento;
use App\Models\EmpresaConcedente;
use App\Models\Estagio;
use App\Models\ProfessorOrientador;
use App\Models\User;
use App\Models\Vaga;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DashboardMetricsService
{
    private const CACHE_TTL_SECONDS = 120;

    public function getMetricasDiretor(): array
    {
        return Cache::remember('dashboard:diretor', self::CACHE_TTL_SECONDS, function () {
            $estagiosAtivos = Estagio::where('status', StatusEstagio::EM_ANDAMENTO)->count();
            $estagiosTotal = Estagio::count();

            $estagiosEmAnalise = Estagio::where('status', StatusEstagio::EM_ANALISE)->count();
            $estagiosConcluidos = Estagio::where('status', StatusEstagio::CONCLUIDO)->count();
            $estagiosEncerrados = Estagio::whereIn('status', [StatusEstagio::ENCERRADO, StatusEstagio::CANCELADO_DESVIO_FUNCAO])->count();

            $statusItens = [
                ['id' => 1, 'rotulo' => 'Ativos', 'valor' => $estagiosAtivos, 'cor' => '#2E7D32'],
                ['id' => 2, 'rotulo' => 'Em andamento', 'valor' => $estagiosAtivos, 'cor' => '#1E3A8A'],
                ['id' => 3, 'rotulo' => 'Concluídos', 'valor' => $estagiosConcluidos, 'cor' => '#6B7280'],
                ['id' => 4, 'rotulo' => 'Encerrados', 'valor' => $estagiosEncerrados, 'cor' => '#EF4444'],
            ];

            $documentosPendentesQuery = Documento::with(['aluno.usuario', 'estagio.empresa'])
                ->whereIn('status', [StatusDocumento::PENDENTE, StatusDocumento::EM_ANALISE, StatusDocumento::NECESSITA_AJUSTES]);

            $totalDocumentosPendentes = (clone $documentosPendentesQuery)->count();

            $pendencias = $documentosPendentesQuery
                ->latest()
                ->limit(5)
                ->get()
                ->map(function ($doc) {
                    $nomeAluno = $doc->aluno?->usuario?->nome ?? 'Discente';
                    $nomeEmpresa = $doc->estagio?->empresa?->razao_social ?? 'Empresa Concedente';
                    $statusValor = $doc->status instanceof StatusDocumento ? $doc->status->value : $doc->status;
                    $statusLabel = match ($statusValor) {
                        'PENDENTE' => 'Pendente',
                        'EM_ANALISE' => 'Em análise',
                        'NECESSITA_AJUSTES' => 'Requer ajuste',
                        default => 'Pendente',
                    };

                    return [
                        'id' => $doc->id,
                        'nome' => $nomeAluno,
                        'descricao' => $doc->tipo instanceof \BackedEnum ? $doc->tipo->value : (string) $doc->tipo,
                        'empresa' => $nomeEmpresa,
                        'data' => $doc->created_at ? $doc->created_at->format('d/m/Y') : date('d/m/Y'),
                        'status' => $statusLabel,
                        'acoes' => in_array($statusLabel, ['Pendente', 'Em análise']) ? ['Analisar'] : ['Ver'],
                    ];
                })
                ->values()
                ->toArray();

            $vagasAbertas = Vaga::where('status', StatusVaga::ATIVA)->count();

            $limiteVencimento = Carbon::now()->addDays(30);
            $conveniosVencendo = Convenio::with('empresa')
                ->where('status', StatusConvenio::ATIVO)
                ->whereNotNull('data_vencimento')
                ->where('data_vencimento', '<=', $limiteVencimento)
                ->where('data_vencimento', '>=', Carbon::now())
                ->orderBy('data_vencimento')
                ->limit(5)
                ->get();

            $prazosProximosCount = $conveniosVencendo->count();

            $proximosVencimentos = $conveniosVencendo->map(function ($conv) {
                $diasRestantes = Carbon::now()->diffInDays(Carbon::parse($conv->data_vencimento), false);
                $diasTexto = $diasRestantes <= 0 ? 'Vence hoje' : ($diasRestantes == 1 ? 'Vence em 1 dia' : "Vence em {$diasRestantes} dias");

                return [
                    'id' => $conv->id,
                    'titulo' => 'Convênio - ' . ($conv->empresa?->razao_social ?? 'Empresa'),
                    'prazo' => $diasTexto,
                    'cor' => $diasRestantes <= 7 ? '#EF4444' : '#F59E0B',
                ];
            })->values()->toArray();

            $atividadesRecentes = [];
            $ultimasVagas = Vaga::with('empresa')->latest()->limit(2)->get();
            foreach ($ultimasVagas as $vaga) {
                $atividadesRecentes[] = [
                    'id' => 'vaga-' . $vaga->id,
                    'titulo' => 'Nova vaga: ' . $vaga->titulo . ' - ' . ($vaga->empresa?->razao_social ?? 'Empresa'),
                    'tempo' => $vaga->created_at ? $vaga->created_at->diffForHumans() : 'Recentemente',
                    'cor' => '#2E7D32',
                ];
            }

            $ultimosEstagios = Estagio::with(['aluno.usuario'])->latest()->limit(2)->get();
            foreach ($ultimosEstagios as $estagio) {
                $atividadesRecentes[] = [
                    'id' => 'estagio-' . $estagio->id,
                    'titulo' => 'Estágio cadastrado: ' . ($estagio->aluno?->usuario?->nome ?? 'Aluno'),
                    'tempo' => $estagio->created_at ? $estagio->created_at->diffForHumans() : 'Recentemente',
                    'cor' => '#1565C0',
                ];
            }

            return [
                'indicadores' => [
                    [
                        'id' => 1,
                        'titulo' => 'Estágios ativos',
                        'valor' => (string) $estagiosAtivos,
                        'texto' => "Total de {$estagiosTotal} no sistema",
                        'icone' => 'bi bi-briefcase fs-4',
                        'cor' => '#2E7D32',
                        'corFundo' => '#E8F5E9',
                    ],
                    [
                        'id' => 2,
                        'titulo' => 'Documentos pendentes',
                        'valor' => (string) $totalDocumentosPendentes,
                        'texto' => 'Aguardando análise',
                        'icone' => 'bi bi-file-earmark-text fs-4',
                        'cor' => '#F57F17',
                        'corFundo' => '#FFF8E1',
                    ],
                    [
                        'id' => 3,
                        'titulo' => 'Vagas abertas',
                        'valor' => (string) $vagasAbertas,
                        'texto' => 'Publicadas para discentes',
                        'icone' => 'bi bi-building fs-4',
                        'cor' => '#1565C0',
                        'corFundo' => '#E3F2FD',
                    ],
                    [
                        'id' => 4,
                        'titulo' => 'Prazos próximos',
                        'valor' => (string) $prazosProximosCount,
                        'texto' => 'Convênios a expirar em até 30 dias',
                        'icone' => 'bi bi-exclamation-circle fs-4',
                        'cor' => '#D32F2F',
                        'corFundo' => '#FDECEA',
                    ],
                ],
                'estagios_por_status' => [
                    'total' => $estagiosTotal,
                    'itens' => $statusItens,
                ],
                'pendencias' => $pendencias,
                'proximos_vencimentos' => $proximosVencimentos,
                'atividades_recentes' => $atividadesRecentes,
            ];
        });
    }

    public function getMetricasEmpresa(User $user): array
    {
        $empresa = EmpresaConcedente::where('user_id', $user->id)->first();
        $empresaId = $empresa?->id ?? 0;

        $cacheKey = "dashboard:empresa:{$empresaId}";

        return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($empresaId) {
            $vagasAtivas = Vaga::where('empresa_id', $empresaId)
                ->where('status', StatusVaga::ATIVA)
                ->count();

            $vagasIds = Vaga::where('empresa_id', $empresaId)->pluck('id');

            $candidatosTotais = Candidatura::whereIn('vaga_id', $vagasIds)->count();

            $candidatosTriagem = Candidatura::whereIn('vaga_id', $vagasIds)
                ->where('status', StatusCandidatura::EM_ANALISE)
                ->count();

            $estagiariosAtivos = Estagio::where('empresa_concedente_id', $empresaId)
                ->where('status', StatusEstagio::EM_ANDAMENTO)
                ->count();

            return [
                'vagas_ativas' => $vagasAtivas,
                'candidatos_totais' => $candidatosTotais,
                'candidatos_triagem' => $candidatosTriagem,
                'estagiarios_ativos' => $estagiariosAtivos,
                'indicadores' => [
                    [
                        'titulo' => 'Vagas ativas',
                        'valor' => $vagasAtivas,
                        'texto' => 'Oportunidades abertas',
                        'variante' => 'azul',
                    ],
                    [
                        'titulo' => 'Candidatos totais',
                        'valor' => $candidatosTotais,
                        'texto' => 'Inscrições recebidas',
                        'variante' => 'verde',
                    ],
                    [
                        'titulo' => 'Em triagem',
                        'valor' => $candidatosTriagem,
                        'texto' => 'Aguardando avaliação',
                        'variante' => 'ambar',
                    ],
                    [
                        'titulo' => 'Estagiários ativos',
                        'valor' => $estagiariosAtivos,
                        'texto' => 'Sob supervisão na empresa',
                        'variante' => 'cinza',
                    ],
                ],
            ];
        });
    }

    public function getMetricasProfessor(User $user): array
    {
        $professor = ProfessorOrientador::where('usuario_id', $user->id)->first();
        $professorId = $professor?->id ?? 0;

        $cacheKey = "dashboard:professor:{$professorId}";

        return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($professorId) {
            $estagiosQuery = Estagio::where('professor_orientador_id', $professorId);

            $estagiariosAtivos = (clone $estagiosQuery)
                ->where('status', StatusEstagio::EM_ANDAMENTO)
                ->count();

            $totalDiscentes = (clone $estagiosQuery)
                ->distinct('aluno_id')
                ->count('aluno_id');

            $estagiosIds = (clone $estagiosQuery)->pluck('id');

            $pendenciasRelatorios = Documento::whereIn('estagio_id', $estagiosIds)
                ->whereIn('tipo', ['RELATORIO_PARCIAL', 'RELATORIO_FINAL'])
                ->whereIn('status', [StatusDocumento::PENDENTE, StatusDocumento::EM_ANALISE, StatusDocumento::AGUARDANDO_ORIENTADOR])
                ->count();

            $alunosSemVinculo = Aluno::whereDoesntHave('estagios', function ($query) {
                $query->whereIn('status', [StatusEstagio::EM_ANDAMENTO, StatusEstagio::EM_ANALISE]);
            })->count();

            return [
                'total_discentes_orientados' => $totalDiscentes,
                'estagiarios_ativos' => $estagiariosAtivos,
                'pendencias_relatorios' => $pendenciasRelatorios,
                'alunos_sem_vinculo' => $alunosSemVinculo,
                'indicadores' => [
                    [
                        'titulo' => 'Total de discentes orientados',
                        'valor' => $totalDiscentes,
                        'texto' => 'Alunos vinculados à sua orientação',
                        'variante' => 'azul',
                    ],
                    [
                        'titulo' => 'Estagiários ativos',
                        'valor' => $estagiariosAtivos,
                        'texto' => 'Estágios regulares vigentes',
                        'variante' => 'verde',
                    ],
                    [
                        'titulo' => 'Pendências de relatórios',
                        'valor' => $pendenciasRelatorios,
                        'texto' => 'Relatórios pendentes de análise',
                        'variante' => 'ambar',
                    ],
                    [
                        'titulo' => 'Alunos sem vínculo',
                        'valor' => $alunosSemVinculo,
                        'texto' => 'Discentes disponíveis para estágio',
                        'variante' => 'cinza',
                    ],
                ],
            ];
        });
    }

    public function getMetricasAluno(User $user): array
    {
        $aluno = Aluno::where('usuario_id', $user->id)->first();
        $alunoId = $aluno?->id ?? 0;

        $cacheKey = "dashboard:aluno:{$alunoId}";

        return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($aluno, $alunoId) {
            $estagioAtivo = Estagio::with(['empresa', 'orientador.usuario', 'supervisor'])
                ->where('aluno_id', $alunoId)
                ->where('status', StatusEstagio::EM_ANDAMENTO)
                ->first();

            $horasCumpridas = $aluno ? (float) $aluno->carga_horaria_cumprida : 0.0;
            $horasExigidas = $aluno ? (float) $aluno->cargaHorariaExigida() : 200.0;
            if ($horasExigidas <= 0) {
                $horasExigidas = 200.0;
            }
            $percentual = min(100, round(($horasCumpridas / $horasExigidas) * 100));

            $pendenciasEnvio = Documento::where('aluno_id', $alunoId)
                ->whereIn('status', [StatusDocumento::PENDENTE, StatusDocumento::NECESSITA_AJUSTES])
                ->count();

            $candidaturasAndamento = Candidatura::where('aluno_id', $alunoId)
                ->where('status', StatusCandidatura::EM_ANALISE)
                ->count();

            $resumoEstagio = null;
            if ($estagioAtivo) {
                $resumoEstagio = [
                    'id' => $estagioAtivo->id,
                    'empresa' => $estagioAtivo->empresa?->razao_social ?? 'Empresa Concedente',
                    'cargo' => $estagioAtivo->cargo ?? 'Estagiário',
                    'data_inicio' => $estagioAtivo->data_inicio ? Carbon::parse($estagioAtivo->data_inicio)->format('d/m/Y') : null,
                    'data_termino' => $estagioAtivo->data_termino ? Carbon::parse($estagioAtivo->data_termino)->format('d/m/Y') : null,
                    'carga_horaria_semanal' => $estagioAtivo->carga_horaria_semanal,
                    'status' => $estagioAtivo->status instanceof \BackedEnum ? $estagioAtivo->status->value : $estagioAtivo->status,
                ];
            }

            return [
                'estagio_ativo' => $resumoEstagio,
                'progresso_horas' => [
                    'horas_cumpridas' => $horasCumpridas,
                    'horas_exigidas' => $horasExigidas,
                    'percentual' => $percentual,
                ],
                'pendencias_envio' => $pendenciasEnvio,
                'candidaturas_andamento' => $candidaturasAndamento,
                'indicadores' => [
                    [
                        'titulo' => 'Status do estágio',
                        'valor' => $estagioAtivo ? 'Ativo' : 'Sem vínculo',
                        'texto' => $estagioAtivo ? ($estagioAtivo->empresa?->razao_social ?? 'Em andamento') : 'Nenhum estágio em andamento',
                        'variante' => $estagioAtivo ? 'verde' : 'cinza',
                    ],
                    [
                        'titulo' => 'Progresso da meta',
                        'valor' => "{$percentual}%",
                        'texto' => "{$horasCumpridas}h de {$horasExigidas}h cumpridas",
                        'variante' => 'azul',
                    ],
                    [
                        'titulo' => 'Pendências de envio',
                        'valor' => $pendenciasEnvio,
                        'texto' => 'Documentos aguardando envio ou ajuste',
                        'variante' => 'ambar',
                    ],
                    [
                        'titulo' => 'Candidaturas ativas',
                        'valor' => $candidaturasAndamento,
                        'texto' => 'Processos seletivos em andamento',
                        'variante' => 'azul',
                    ],
                ],
            ];
        });
    }

    public static function limparCache(): void
    {
        Cache::forget('dashboard:diretor');
    }
}
