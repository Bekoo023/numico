<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, Notifiable, HasApiTokens;

    protected $table = 'gebruikers';

    protected $fillable = [
        'voornaam',
        'achternaam',
        'leeftijd',
        'aanhef',
        'bedrijfsnaam',
        'aantal_werknemers',
        'kvk_nummer',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'weekly_mail_sent_for',
        'quarter_mail_sent_for',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'autopilot_paused_at' => 'datetime',
            'weekly_mail_off_at' => 'datetime',
            'password'          => 'hashed', // => geen Hash::make() in controller
        ];
    }
}
