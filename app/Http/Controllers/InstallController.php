<?php

namespace App\Http\Controllers;

use App\Actions\ProvisionWorkspace;
use App\Support\Installer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

class InstallController extends Controller
{
    public function __invoke(Request $request, Installer $installer, ProvisionWorkspace $provision): Response
    {
        abort_unless($request->isSecure() && $installer->secret() !== null, 404);

        if ($request->isMethod('GET')) {
            return $this->page();
        }

        $secret = $installer->secret();
        abort_unless($secret !== null && is_string($request->input('setup_secret')) && hash_equals($secret, $request->input('setup_secret')), 404);
        $validator = Validator::make($request->all(), [
            'step' => ['required', Rule::in(['preflight', 'install'])],
            'url' => ['required', 'url:https', 'max:255', 'regex:~^https://[a-z0-9.-]+(?::[0-9]+)?/?$~iD'],
            'driver' => ['required', Rule::in(['mysql', 'mariadb'])],
            'host' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9.:-]+$/D'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'database' => ['required', 'regex:/^[a-zA-Z0-9_-]+$/D', 'max:64'],
            'username' => ['required', 'string', 'max:100'],
            'db_password' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:120'],
            'workspace' => ['required', 'string', 'max:120'],
            'timezone' => ['nullable', 'timezone:all', 'max:64'],
            'slug' => ['required', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', 'max:80'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:12', 'max:72'],
            'smtp_host' => ['nullable', 'string', 'max:255', 'regex:/^[a-zA-Z0-9.:-]+$/D'],
            'smtp_port' => ['nullable', 'integer', 'between:1,65535'],
            'smtp_username' => ['nullable', 'string', 'max:255'],
            'smtp_password' => ['nullable', 'string', 'max:255'],
            'smtp_from' => ['nullable', 'email', 'max:255'],
        ]);
        if ($validator->fails()) {
            return $this->page($validator->errors()->all(), status: 422);
        }

        $input = $validator->validated();
        $step = $input['step'];
        unset($input['step']);

        try {
            if ($step === 'preflight') {
                $installer->preflight($input, $secret);

                return $this->page(message: 'Preflight passed. Enter the same settings and select Install SupportDesk.');
            }
            $installer->install($input, $secret, $provision);
        } catch (Throwable) {
            return $this->page(['Setup did not finish. Check the dedicated database credentials, the writable application directories, and the required extensions. To resume, submit the same settings.'], status: 422);
        }

        return $this->page(message: 'SupportDesk is installed.', login: rtrim($input['url'], '/').'/login');
    }

    private function page(array $errors = [], ?string $message = null, ?string $login = null, int $status = 200): Response
    {
        return response()->view('install', compact('errors', 'message', 'login'), $status, [
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
            'Content-Security-Policy' => "default-src 'none'; style-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'",
        ]);
    }
}
