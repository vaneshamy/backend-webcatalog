<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Email reset kata sandi berbahasa Indonesia, dengan link ke halaman reset di frontend (bukan Laravel).
        ResetPassword::toMailUsing(fn (User $user, string $token): MailMessage => (new MailMessage)
            ->subject('Atur Ulang Kata Sandi Admin Kencana')
            ->greeting("Halo, {$user->name}")
            ->line('Kami menerima permintaan untuk mengatur ulang kata sandi akun admin Anda.')
            ->action('Atur Ulang Kata Sandi', config('app.frontend_url').'/reset-password?'
                .http_build_query(['token' => $token, 'email' => $user->email]))
            ->line('Link ini berlaku selama 60 menit.')
            ->line('Jika Anda tidak meminta pengaturan ulang, abaikan email ini.'));
    }
}
