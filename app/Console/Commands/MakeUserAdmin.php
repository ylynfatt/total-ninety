<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Promotes or demotes an administrator. Admin status is deliberately not
 * mass-assignable and has no web route, so this is the only way in.
 */
class MakeUserAdmin extends Command
{
    protected $signature = 'user:admin {email : The account to promote} {--revoke : Remove administrator access instead}';

    protected $description = 'Grant or revoke administrator access for a user';

    public function handle(): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();

        if ($user === null) {
            $this->error("No user with email [{$this->argument('email')}].");

            return self::FAILURE;
        }

        $makeAdmin = ! $this->option('revoke');

        if ($user->is_admin === $makeAdmin) {
            $this->info("{$user->email} is already ".($makeAdmin ? 'an administrator' : 'a regular user').'.');

            return self::SUCCESS;
        }

        $user->forceFill(['is_admin' => $makeAdmin])->save();

        $this->info("{$user->email} is now ".($makeAdmin ? 'an administrator' : 'a regular user').'.');

        return self::SUCCESS;
    }
}
