<?php

use App\Models\Admin;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Validator;

// The panel has no screen to manage admins (ADMIN_PANEL.md §2). Create or update them here.
Artisan::command('hajri:admin {email} {--name=} {--role=support} {--password=} {--disable}', function (string $email) {
    $admin = Admin::firstOrNew(['email' => strtolower(trim($email))]);

    $data = [
        'email' => $admin->email,
        'name' => $this->option('name') ?: ($admin->name ?? $this->ask('Name')),
        'role' => $this->option('role'),
        'password' => $this->option('password') ?: ($admin->exists ? null : $this->secret('Initial password (min 8 characters)')),
    ];

    $validator = Validator::make($data, [
        'email' => ['required', 'email'],
        'name' => ['required', 'string', 'max:255'],
        'role' => ['required', 'in:admin,support'],
        'password' => [$admin->exists ? 'nullable' : 'required', 'string', 'min:8'],
    ]);

    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }

    $admin->fill(array_filter($data, fn ($v) => $v !== null));
    $admin->is_active = ! $this->option('disable');
    $admin->save();

    $this->info(($admin->wasRecentlyCreated ? 'Created' : 'Updated')." {$admin->role} {$admin->email}".($admin->is_active ? '' : ' (disabled)'));
})->purpose('Create or update a Hajri Book admin panel user');
