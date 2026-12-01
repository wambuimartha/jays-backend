<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class MakeStaffCommand extends Command
{
    protected $signature = 'jays:make-staff {email} {name}';
    protected $description = 'Create a new staff user without a password (signs in via OTP code)';

    public function handle()
    {
        $email = strtolower(trim($this->argument('email')));
        $name = trim($this->argument('name'));

        $user = User::where('email', $email)->first();

        if ($user) {
            $user->update([
                'name' => $name,
                'role' => 'staff',
                'status' => 'active',
                'access_level' => 'active',
            ]);
            $this->info("Updated existing user {$email} to staff role.");
        } else {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'role' => 'staff',
                'status' => 'active',
                'access_level' => 'active',
                'password' => null,
                'password_set_at' => null,
            ]);
            $this->info("Created new staff user {$name} ({$email}).");
        }

        audit('staff_created_or_updated', $user, ['email' => $email, 'name' => $name]);

        return 0;
    }
}
