<?php

namespace App\Console\Commands;

use App\Models\Nelayan;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateAquaCrabAccount extends Command
{
    protected $signature = 'aquacrab:account {email : Email pengguna} {--name= : Nama pengguna} {--password-stdin : Baca kata sandi dari stdin tanpa menampilkannya}';

    protected $description = 'Membuat akun AquaCrab dan meminta kata sandi secara privat';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $name = trim((string) $this->option('name'));
        if (in_array($email, ['budi.santoso@aquacrab.io', 'robi.petambak@aquacrab.io'], true)) {
            $this->error('Gunakan alamat email pengguna yang sebenarnya.');

            return self::FAILURE;
        }

        if (Validator::make(compact('email', 'name'), [
            'email' => ['required', 'email', 'max:254', 'unique:users,email'],
            'name' => ['required', 'string', 'max:120'],
        ])->fails()) {
            $this->error('Gunakan nama dan email valid yang belum terdaftar.');

            return self::FAILURE;
        }

        $fromStdin = (bool) $this->option('password-stdin');
        if (! $fromStdin && ! $this->input->isInteractive()) {
            $this->error('Jalankan perintah secara interaktif agar kata sandi dapat dimasukkan dengan aman.');

            return self::FAILURE;
        }

        $password = $fromStdin
            ? rtrim((string) fgets(STDIN, 256), "\r\n")
            : (string) $this->secret('Kata sandi baru (minimal 16 karakter)', false);
        if (strlen($password) > 72 || str_contains($password, "\0")
            || Validator::make(['password' => $password], ['password' => ['required', Password::min(16)]])->fails()
            || (! $fromStdin && $password !== $this->secret('Ulangi kata sandi', false))) {
            $this->error('Kata sandi tidak memenuhi persyaratan atau konfirmasi berbeda.');

            return self::FAILURE;
        }

        $role = in_array($email, config('services.aquacrab.technician_emails', []), true) ? 'teknisi' : 'nelayan';
        try {
            DB::transaction(function () use ($email, $name, $password, $role): void {
                $user = User::create(compact('email', 'name', 'password'));

                if ($role === 'nelayan') {
                    Nelayan::create(['user_id' => $user->id, 'nama' => $name]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            $this->error('Alamat email tersebut sudah terdaftar.');

            return self::FAILURE;
        }

        $this->info("Akun {$role} dibuat.");

        return self::SUCCESS;
    }
}
