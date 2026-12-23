<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public function aquaCrabRole(): ?string
    {
        $email = strtolower($this->email);
        if (! app()->environment('testing')
            && in_array($email, ['budi.santoso@aquacrab.io', 'robi.petambak@aquacrab.io'], true)) {
            return null;
        }

        if (in_array($email, config('services.aquacrab.technician_emails', []), true)) {
            return 'teknisi';
        }

        return Nelayan::where('user_id', $this->id)->exists() ? 'nelayan' : null;
    }

    public function hasTechnicalAccess(): bool
    {
        return $this->aquaCrabRole() === 'teknisi';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
