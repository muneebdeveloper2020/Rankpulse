<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CreateOwner extends Command
{
    protected $signature = 'rankpulse:create-owner';

    protected $description = 'Create an owner and workspace without opening public registration';

    public function handle(): int
    {
        $name = trim((string) $this->ask('Owner name'));
        $email = strtolower(trim((string) $this->ask('Owner email')));
        $organization = trim((string) $this->ask('Workspace name'));
        $password = (string) $this->secret('Password (minimum 12 characters)');
        $confirmation = (string) $this->secret('Confirm password');

        $validator = Validator::make(compact('name', 'email', 'organization', 'password', 'confirmation'), [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'organization' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string', 'min:12', 'same:confirmation'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($name, $email, $organization, $password): void {
            $user = User::create(compact('name', 'email', 'password'));
            $organizationId = DB::table('organizations')->insertGetId([
                'name' => $organization,
                'combination_limit' => 250,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('memberships')->insert([
                'organization_id' => $organizationId,
                'user_id' => $user->id,
                'role' => 'owner',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->info('Owner and workspace created. Public registration can stay disabled.');

        return self::SUCCESS;
    }
}
