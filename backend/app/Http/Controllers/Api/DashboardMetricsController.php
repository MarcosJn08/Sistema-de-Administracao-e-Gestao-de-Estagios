<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DashboardAlunoResource;
use App\Http\Resources\DashboardDiretorResource;
use App\Http\Resources\DashboardEmpresaResource;
use App\Http\Resources\DashboardProfessorResource;
use App\Services\DashboardMetricsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardMetricsController extends Controller
{
    public function __construct(
        private readonly DashboardMetricsService $metricsService
    ) {}

    public function diretor(Request $request): JsonResponse
    {
        $metricas = $this->metricsService->getMetricasDiretor();

        return response()->json([
            'success' => true,
            'message' => 'Métricas do dashboard do diretor obtidas com sucesso.',
            'data' => (new DashboardDiretorResource($metricas))->resolve(),
        ]);
    }

    public function empresa(Request $request): JsonResponse
    {
        $metricas = $this->metricsService->getMetricasEmpresa($request->user());

        return response()->json([
            'success' => true,
            'message' => 'Métricas do dashboard da empresa obtidas com sucesso.',
            'data' => (new DashboardEmpresaResource($metricas))->resolve(),
        ]);
    }

    public function professor(Request $request): JsonResponse
    {
        $metricas = $this->metricsService->getMetricasProfessor($request->user());

        return response()->json([
            'success' => true,
            'message' => 'Métricas do dashboard do professor obtidas com sucesso.',
            'data' => (new DashboardProfessorResource($metricas))->resolve(),
        ]);
    }

    public function aluno(Request $request): JsonResponse
    {
        $metricas = $this->metricsService->getMetricasAluno($request->user());

        return response()->json([
            'success' => true,
            'message' => 'Métricas do dashboard do aluno obtidas com sucesso.',
            'data' => (new DashboardAlunoResource($metricas))->resolve(),
        ]);
    }
}
