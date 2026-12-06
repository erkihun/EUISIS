<?php

namespace Modules\Court\Domain\Models;

use App\Casts\EncryptedNationalId;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Modules\Court\Domain\Models\Concerns\ApplicantMessages;

class Applicant extends Authenticatable implements MustVerifyEmailContract
{
    protected $table = 'court_applicants';

    use HasApiTokens, MustVerifyEmailTrait, Notifiable;

    protected $fillable = [
        'first_name',
        'middle_name',
        'last_name',
        'gender',
        'position',
        'organization_name',
        'phone',
        'email',
        'address',
        'national_id_number',
        'password',
        'is_active',
        'is_lawyer',
        'lawyer_document_path',
    ];

    protected $hidden = ['password', 'remember_token', 'national_id_hash'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'is_lawyer' => 'boolean',
            'lawyer_verified_at' => 'datetime',
            'lawyer_applied_at' => 'datetime',
            'lawyer_refused_at' => 'datetime',
        ];
    }

    /**
     * Stored encrypted with its lookup hash (ADR 0058); presented as
     * "0000 0000 0000 0000" (or "0000 0000 0000" for a 12-digit FIN).
     */
    protected function nationalIdNumber(): Attribute
    {
        $cast = new EncryptedNationalId;

        return Attribute::make(
            set: fn ($value, array $attributes) => $cast->set($this, 'national_id_number', preg_replace('/\D/', '', (string) $value), $attributes),
            get: function ($value, array $attributes) use ($cast) {
                $plain = $cast->get($this, 'national_id_number', $value, $attributes);

                return $plain ? trim(chunk_split(preg_replace('/\D/', '', $plain), 4, ' ')) : '';
            },
        );
    }

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->middle_name} {$this->last_name}");
    }

    /** Send custom verification email. */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(app(ApplicantMessages::class)->verifyEmail());
    }

    /** Send custom password reset email. */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(app(ApplicantMessages::class)->resetPassword((string) $token));
    }
}
