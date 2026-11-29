<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Docs\LandingPageDocs;
use App\Http\Resources\EstatisticasLandingResource;
use App\Services\LandingPageService;
use Illuminate\Http\JsonResponse;

class LandingPageController extends Controller
{
    use LandingPageDocs;

    public function __construct(private readonly LandingPageService $service) {}

    public function estatisticas(): JsonResponse
    {
        return $this->successResponse(
            new EstatisticasLandingResource($this->service->estatisticas()),
            'Estatísticas consultadas com sucesso.'
        );
    }

    public function vagasRecentes(): JsonResponse
    {
        return $this->successResponse($this->service->vagasRecentes());
    }
}
