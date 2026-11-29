<?php

namespace App\Http\Middleware;

use App\Enums\StatusConvenio;
use App\Models\SupervisorEmpresa;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ExigeConvenioEmpresaVigente
{
    public function handle(Request $request, Closure $next, ?string $contexto = null): Response
    {
        $usuario = $request->user();
        if ($usuario?->role === 'empresa') {
            $empresa = $usuario->empresaConcedente()->with('convenio')->first();
            if (! $empresa && $contexto === 'estagios') {
                $vinculos = SupervisorEmpresa::where('usuario_id', $usuario->id)
                    ->with('empresa.convenio')->limit(2)->get();
                $empresa = $vinculos->count() === 1 ? $vinculos->first()->empresa : null;
            }
            abort_unless($empresa?->convenio?->statusEfetivo() === StatusConvenio::ATIVO, 403,
                'As funções da empresa só estão disponíveis com convênio vigente.');
        }

        return $next($request);
    }
}
