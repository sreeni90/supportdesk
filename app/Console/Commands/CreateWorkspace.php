<?php

namespace App\Console\Commands;

use App\Actions\ProvisionWorkspace;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateWorkspace extends Command
{
    protected $signature = 'supportdesk:workspace {slug} {name} {owner-email}';

    protected $description = 'Create a support portal with a verified owner and a General department';

    public function handle(ProvisionWorkspace $provision): int
    {
        $values = [
            'slug' => $this->argument('slug'),
            'name' => trim($this->argument('name')),
            'owner_email' => Str::lower(trim($this->argument('owner-email'))),
        ];
        $validator = Validator::make($values, [
            'slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', 'unique:workspaces'],
            'name' => ['required', 'string', 'max:120'],
            'owner_email' => ['required', 'email', 'max:255'],
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $owner = User::where('email', $values['owner_email'])->whereNotNull('email_verified_at')->first();

        if (! $owner) {
            $this->error('Register and verify the owner account before creating the workspace.');

            return self::FAILURE;
        }

        $workspace = $provision->handle($owner, $values['slug'], $values['name']);

        $this->info(route('portal.index', $workspace->slug));

        return self::SUCCESS;
    }
}
