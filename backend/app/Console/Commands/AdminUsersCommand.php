<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class AdminUsersCommand extends Command
{
    protected $signature = 'admin:users';

    protected $description = 'List every account that can sign in to the admin';

    public function handle(): int
    {
        $this->table(
            ['ID', 'Name', 'Email', 'Role', 'Created'],
            User::query()->where('role', '!=', 'client')->orderBy('created_at')->get()
                ->map(fn (User $user) => [$user->id, $user->name, $user->email, $user->role, (string) $user->created_at])
        );

        return self::SUCCESS;
    }
}
