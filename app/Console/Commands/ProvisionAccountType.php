<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('temanut:account-type {username} {type}')]
#[Description('Set a public account type through trusted provisioning')]
class ProvisionAccountType extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $type = (string) $this->argument('type');
        if (! in_array($type, ['student', 'developer', 'official'], true)) {
            $this->error('Unsupported account type.');

            return self::FAILURE;
        }
        $user = User::query()->where('username', (string) $this->argument('username'))
            ->whereIn('account_type', ['student', 'developer', 'official'])->first();
        if (! $user) {
            $this->error('User not found.');

            return self::FAILURE;
        }
        $user->forceFill(['account_type' => $type])->save();
        $this->info('Account type updated.');

        return self::SUCCESS;
    }
}
