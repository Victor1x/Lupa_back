<?php

namespace App\Models;

use App\Enums\Papel;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\{Fillable, Hidden};
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $username
 * @property string $name
 * @property string|null $email
 * @property \Illuminate\Support\Carbon|null $email_verified_at
 * @property string $password
 * @property Papel $papel
 * @property \Illuminate\Support\Carbon|null $desativado_em
 * @property string|null $remember_token
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Cartao> $cartoes
 * @property-read int|null $cartoes_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Conexao> $conexoes
 * @property-read int|null $conexoes_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Conta> $contas
 * @property-read int|null $contas_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Divida> $dividas
 * @property-read int|null $dividas_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Lancamento> $lancamentos
 * @property-read int|null $lancamentos_count
 * @property-read \Illuminate\Notifications\DatabaseNotificationCollection<int, \Illuminate\Notifications\DatabaseNotification> $notifications
 * @property-read int|null $notifications_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Laravel\Sanctum\PersonalAccessToken> $tokens
 * @property-read int|null $tokens_count
 * @method static \Database\Factories\UserFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereDesativadoEm($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereEmailVerifiedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User wherePapel($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User wherePassword($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereRememberToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereUsername($value)
 * @mixin \Eloquent
 */
#[Fillable(['name', 'username', 'password', 'papel', 'desativado_em'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;
    use Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'papel'             => Papel::class,
            'desativado_em'     => 'datetime',
        ];
    }

    public function ehAdmin(): bool
    {
        return $this->papel === Papel::Admin;
    }

    /** Desativado pelo admin: não entra, mas os dados ficam. */
    public function estaAtivo(): bool
    {
        return $this->desativado_em === null;
    }

    /** @return HasMany<Conta, $this> */
    public function contas(): HasMany
    {
        return $this->hasMany(Conta::class);
    }

    /** @return HasMany<Cartao, $this> */
    public function cartoes(): HasMany
    {
        return $this->hasMany(Cartao::class);
    }

    /** @return HasMany<Lancamento, $this> */
    public function lancamentos(): HasMany
    {
        return $this->hasMany(Lancamento::class);
    }

    /** @return HasMany<Conexao, $this> */
    public function conexoes(): HasMany
    {
        return $this->hasMany(Conexao::class);
    }

    /** @return HasMany<Divida, $this> */
    public function dividas(): HasMany
    {
        return $this->hasMany(Divida::class);
    }
}
