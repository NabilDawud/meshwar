<?php

namespace App\Console\Commands;

use App\Models\AdminAction;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SetAdminCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'meshwar:admin
                            {email : The email of an account that has signed in with Google}
                            {--remove : Take admin access away from this account}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Make one account the only admin, or take admin access away. There is no other way to do this';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $account = User::query()->whereNotNull('google_id')->firstWhere('email', $this->argument('email'));

        if (! $account) {
            $this->error('No account with this email has signed in with Google. Sign in on the site first, then run this again.');

            return self::FAILURE;
        }

        if ($account->suspended_at !== null) {
            $this->error('This account is suspended, so it cannot be the admin.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($account): void {
            if ($this->option('remove')) {
                $this->set($account, false);

                return;
            }

            User::query()->where('is_admin', true)->whereKeyNot($account->id)->get()
                ->each(fn (User $admin) => $this->set($admin, false));
            $this->set($account, true);
        });

        $admin = User::query()->firstWhere('is_admin', true);
        $this->info($admin ? "The only admin is now: {$admin->name} ({$admin->email}), account {$admin->id}." : 'Nobody is the admin now.');

        return self::SUCCESS;
    }

    /**
     * Give or take admin access, and write it in the admin's log.
     */
    private function set(User $account, bool $isAdmin): void
    {
        if ($account->is_admin === $isAdmin) {
            return;
        }

        $account->forceFill(['is_admin' => $isAdmin])->save();

        AdminAction::create([
            'action' => $isAdmin ? 'admin_granted' : 'admin_removed',
            'subject' => AdminAction::nameOf($account),
            'before' => $isAdmin ? 'حساب عادي' : 'مدير',
            'after' => $isAdmin ? 'مدير' : 'حساب عادي',
        ]);
    }
}
