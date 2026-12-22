<?php

namespace App\Support;

use App\Actions\ProvisionWorkspace;
use App\Models\User;
use App\Models\Workspace;
use Dotenv\Dotenv;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class Installer
{
    public function secret(): ?string
    {
        if (filled(config('app.key')) || is_file($this->path('installed'))) {
            return null;
        }

        $file = $this->path('setup-secret');
        $secret = is_file($file) && is_readable($file) ? trim(file_get_contents($file)) : '';

        return preg_match('/^[a-f0-9]{64}$/D', $secret) === 1 ? $secret : null;
    }

    public function preflight(array $input, string $secret): void
    {
        if (! extension_loaded('pdo_mysql') || ! is_writable(base_path()) || ! is_writable(storage_path('app')) ||
            ! is_writable(app()->bootstrapPath('cache')) || app()->configurationIsCached() ||
            ! is_file(public_path('build/manifest.json'))) {
            throw new RuntimeException('The PHP MySQL driver, compiled assets, and writable application directories are required. Clear the config cache before setup.');
        }

        if (is_file(base_path('.env'))) {
            $current = Dotenv::parse(file_get_contents(base_path('.env')));
            if (! empty($current['APP_KEY'])) {
                throw new RuntimeException('Setup is already closed.');
            }
        }

        $this->connect($input);
        $tables = DB::connection('supportdesk_setup')->getSchemaBuilder()->getTableListing($input['database'], false);
        if ($tables !== [] && ! $this->journalMatches($input, $secret)) {
            throw new RuntimeException('Choose an empty dedicated database.');
        }

        $this->environment($input, 'base64:'.base64_encode(random_bytes(32)));
    }

    public function install(array $input, string $secret, ProvisionWorkspace $provision): void
    {
        $lock = fopen($this->path('installer-lock'), 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('An installation is in progress.');
        }

        try {
            if ($this->secret() !== $secret) {
                throw new RuntimeException('Setup is already closed.');
            }

            $this->preflight($input, $secret);
            $key = 'base64:'.base64_encode(random_bytes(32));

            if ($this->journalMatches($input, $secret)) {
                $pending = json_decode(file_get_contents($this->path('install-journal')), true, flags: JSON_THROW_ON_ERROR);
                $key = $pending['key'];
            } else {
                $this->write($this->path('install-journal'), json_encode([
                    'fingerprint' => $this->fingerprint($input, $secret),
                    'key' => $key,
                ], JSON_THROW_ON_ERROR));
            }

            $previousConnection = DB::getDefaultConnection();
            DB::setDefaultConnection('supportdesk_setup');
            try {
                if (Artisan::call('migrate', ['--database' => 'supportdesk_setup', '--force' => true]) !== 0) {
                    throw new RuntimeException('Database migrations did not finish. Review the database settings and retry with the same inputs.');
                }

                DB::transaction(function () use ($input, $provision) {
                    if (Workspace::where('slug', $input['slug'])->exists()) {
                        return;
                    }
                    $owner = User::create([
                        'name' => $input['name'],
                        'email' => strtolower($input['email']),
                        'password' => Hash::make($input['password']),
                    ]);
                    $workspace = $provision->handle($owner, $input['slug'], $input['workspace']);
                    $workspace->timezone = $input['timezone'] ?? 'UTC';
                    $workspace->save();
                });

                $this->write(base_path('.env'), $this->environment($input, $key));
                $this->write($this->path('installed'), now()->toIso8601String());
                @unlink($this->path('setup-secret'));
                @unlink($this->path('install-journal'));
            } finally {
                DB::setDefaultConnection($previousConnection);
                DB::purge('supportdesk_setup');
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function connect(array $input): void
    {
        $driver = $input['driver'];
        config(['database.connections.supportdesk_setup' => array_replace(config('database.connections.'.$driver), [
            'url' => null,
            'unix_socket' => '',
            'host' => $input['host'],
            'port' => $input['port'],
            'database' => $input['database'],
            'username' => $input['username'],
            'password' => $input['db_password'],
        ])]);
        DB::purge('supportdesk_setup');
    }

    private function environment(array $input, string $key): string
    {
        $values = [
            'APP_NAME' => 'SupportDesk', 'APP_KEY' => $key, 'APP_URL' => rtrim($input['url'], '/'),
            'APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'DB_CONNECTION' => $input['driver'],
            'DB_HOST' => $input['host'], 'DB_PORT' => $input['port'], 'DB_DATABASE' => $input['database'],
            'DB_USERNAME' => $input['username'], 'DB_PASSWORD' => $input['db_password'],
            'SESSION_DRIVER' => 'file', 'SESSION_SECURE_COOKIE' => 'true', 'CACHE_STORE' => 'file',
            'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => empty($input['smtp_host']) ? 'log' : 'smtp',
            'MAIL_FROM_ADDRESS' => $input['smtp_from'] ?? strtolower($input['email']),
            'MAIL_FROM_NAME' => 'SupportDesk', 'MAIL_HOST' => $input['smtp_host'] ?? 'localhost',
            'MAIL_PORT' => $input['smtp_port'] ?? 587, 'MAIL_USERNAME' => $input['smtp_username'] ?? '',
            'MAIL_PASSWORD' => $input['smtp_password'] ?? '', 'SUPPORTDESK_REGISTRATION' => 'false',
        ];

        $dotenv = '';
        foreach ($values as $name => $value) {
            $escaped = addcslashes((string) $value, '\\"$');
            $dotenv .= $name.'="'.$escaped."\"\n";
        }
        if (Dotenv::parse($dotenv) !== array_map('strval', $values)) {
            throw new RuntimeException('A setup value could not be saved. Remove line breaks or unsupported characters.');
        }

        return $dotenv;
    }

    private function journalMatches(array $input, string $secret): bool
    {
        $file = $this->path('install-journal');
        $record = is_file($file) ? json_decode(file_get_contents($file), true) : null;

        return is_string($record['fingerprint'] ?? null)
            && hash_equals($record['fingerprint'], $this->fingerprint($input, $secret));
    }

    private function fingerprint(array $input, string $secret): string
    {
        ksort($input);

        return hash_hmac('sha256', json_encode($input, JSON_THROW_ON_ERROR), $secret);
    }

    private function path(string $file): string
    {
        return storage_path('app/supportdesk-'.$file);
    }

    private function write(string $path, string $contents): void
    {
        $temporary = tempnam(dirname($path), '.sd-');
        if ($temporary === false) {
            throw new RuntimeException('The private configuration directory could not be written.');
        }
        try {
            if (! chmod($temporary, 0600) || file_put_contents($temporary, $contents) !== strlen($contents) || ! rename($temporary, $path)) {
                throw new RuntimeException('The private configuration could not be saved.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
