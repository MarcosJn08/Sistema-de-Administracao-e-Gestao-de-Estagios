<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;
    use HasFactory;
    use Notifiable;
    use SoftDeletes;

    public const ROLES = ['aluno', 'professor', 'diretor', 'empresa'];

    protected $table = 'usuarios';

    protected $attributes = ['status' => 'ativo'];

    protected $fillable = [
        'nome',
        'name',
        'email',
        'cpf',
        'password',
        'role',
        'perfil',
        'status',
        'matricula',
        'siape',
        'cnpj',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $appends = ['name', 'role', 'is_active'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'perfil' => UserRole::class,
    ];

    public function getMorphClass(): string
    {
        return self::class;
    }

    // Aliases legados em memória. Consultas SQL devem usar nome, perfil e status.
    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn ($value, array $attributes) => $attributes['nome'] ?? null,
            set: fn (?string $value): array => ['nome' => $value],
        );
    }

    protected function role(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->perfil === null ? null : strtolower($this->perfil->value),
            set: fn (UserRole|string|null $value): array => [
                'perfil' => $value instanceof UserRole ? $value->value : ($value === null ? null : strtoupper($value)),
            ],
        );
    }

    protected function isActive(): Attribute
    {
        return Attribute::make(
            get: fn (): bool => $this->status === 'ativo',
            set: fn (bool $value): array => ['status' => $value ? 'ativo' : 'inativo'],
        );
    }

    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (string $value): string => Str::lower(trim($value)),
        );
    }

    protected function matricula(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => $value === null ? null : trim($value),
        );
    }

    protected function siape(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => $value === null ? null : trim($value),
        );
    }

    protected function cnpj(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => $value === null ? null : Str::upper(str_replace(['.', '/', '-', ' '], '', $value)),
        );
    }

    protected function cpf(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => $value === null ? null : preg_replace('/\D/', '', $value),
        );
    }

    public function canAuthenticate(): bool
    {
        if ($this->status !== 'ativo' || $this->perfil === null
            || ! filter_var($this->email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        if (app()->environment('testing') && str_ends_with($this->email, '.test')) {
            return true;
        }

        $domain = Str::afterLast(Str::lower($this->email), '@');

        return match ($this->perfil) {
            UserRole::ALUNO => $domain === 'aluno.ifnmg.edu.br',
            UserRole::PROFESSOR, UserRole::DIRETOR => $domain === 'ifnmg.edu.br',
            UserRole::EMPRESA => true,
        };
    }

    public function aluno()
    {
        return $this->hasOne(Aluno::class, 'usuario_id');
    }

    public function perfilAluno(): HasOne
    {
        return $this->hasOne(PerfilAluno::class, 'usuario_id');
    }

    public function professor()
    {
        return $this->hasOne(ProfessorOrientador::class, 'usuario_id');
    }

    public function empresaConcedente(): HasOne
    {
        return $this->hasOne(EmpresaConcedente::class, 'user_id');
    }

    public function temPerfil(UserRole|string ...$perfis): bool
    {
        $valores = array_map(
            fn (UserRole|string $p) => $p instanceof UserRole ? $p->value : strtoupper((string) $p),
            $perfis
        );

        return in_array($this->perfil?->value, $valores, true);
    }
}
