<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class AdminPasswordCommand extends Command
{
    protected $signature = 'admin:password {email}';

    protected $description = 'Change an admin password and sign everyone out';

    public function handle(): int
    {
        $user = User::query()->where('email', strtolower(trim($this->argument('email'))))->first();
        if (! $user) {
            $this->error('No account has that email.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('New password (at least 12 characters)');
        if (strlen($password) < 12 || $password !== $this->secret('Repeat the new password')) {
            $this->error('Too short, or the two entries differ. Nothing was changed.');

            return self::FAILURE;
        }

        $user->update(['password' => $password]);

        // Existing sessions and "remember me" cookies would outlive the old password.
        User::query()->each(fn (User $u) => $u->forceFill(['remember_token' => Str::random(60)])->save());

        $driver = config('session.driver');
        if ($driver === 'database') {
            DB::table(config('session.table'))->delete();
        } elseif ($driver === 'file') {
            foreach (File::files(config('session.files')) as $file) {
                File::delete($file->getPathname());
            }
        } else {
            $this->warn("Password changed, but clear the '{$driver}' sessions yourself.");

            return self::SUCCESS;
        }

        $this->info('Password changed. Everyone has been signed out.');

        return self::SUCCESS;
    }
}
