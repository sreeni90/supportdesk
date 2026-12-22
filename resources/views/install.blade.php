<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Install SupportDesk</title>
@vite('resources/css/app.css')
</head>
<body>
<main class="shell main narrow">
    <h1>Install SupportDesk</h1>
    @if ($message)<p class="notice" role="status">{{ $message }}</p>@endif
    @foreach ($errors as $error)<p class="alert" role="alert">{{ $error }}</p>@endforeach
    @if ($login)
        <a class="button" href="{{ $login }}">Sign in and verify your email</a>
    @else
        <form class="panel auth-panel form" method="post" action="/install" autocomplete="off">
            <div class="field"><label for="setup_secret">One-time setup secret</label><input id="setup_secret" name="setup_secret" type="password" required></div>
            <div class="field"><label for="url">Canonical HTTPS URL</label><input id="url" name="url" type="url" required></div>
            <h2>Database</h2>
            <div class="field"><label for="driver">Engine</label><select id="driver" name="driver"><option value="mysql">MySQL</option><option value="mariadb">MariaDB</option></select></div>
            <div class="field"><label for="host">Host</label><input id="host" name="host" value="localhost" required></div>
            <div class="field"><label for="port">Port</label><input id="port" name="port" type="number" value="3306" required></div>
            <div class="field"><label for="database">Database name</label><input id="database" name="database" required></div>
            <div class="field"><label for="username">Database user</label><input id="username" name="username" required></div>
            <div class="field"><label for="db_password">Database password</label><input id="db_password" name="db_password" type="password" required></div>
            <h2>Owner and workspace</h2>
            <div class="field"><label for="name">Your name</label><input id="name" name="name" required></div>
            <div class="field"><label for="email">Owner email</label><input id="email" name="email" type="email" required></div>
            <div class="field"><label for="password">Owner password</label><input id="password" name="password" type="password" minlength="12" required></div>
            <div class="field"><label for="workspace">Workspace name</label><input id="workspace" name="workspace" required></div>
            <div class="field"><label for="slug">Portal slug</label><input id="slug" name="slug" required pattern="[a-z0-9]+(-[a-z0-9]+)*"></div>
            <div class="field"><label for="setup-timezone">Workspace timezone</label>
                <select id="setup-timezone" name="timezone">
                    @foreach (DateTimeZone::listIdentifiers() as $timezone)
                        <option @selected($timezone === 'UTC')>{{ $timezone }}</option>
                    @endforeach
                </select>
            </div>
            <details>
                <summary>SMTP settings</summary>
                <div class="field"><label for="smtp_host">SMTP host</label><input id="smtp_host" name="smtp_host"></div>
                <div class="field"><label for="smtp_port">SMTP port</label><input id="smtp_port" name="smtp_port" type="number" value="587"></div>
                <div class="field"><label for="smtp_username">SMTP username</label><input id="smtp_username" name="smtp_username"></div>
                <div class="field"><label for="smtp_password">SMTP password</label><input id="smtp_password" name="smtp_password" type="password"></div>
                <div class="field"><label for="smtp_from">Sender email</label><input id="smtp_from" name="smtp_from" type="email"></div>
            </details>
            <div class="actions">
                <button class="quiet-button" type="submit" name="step" value="preflight">Check setup</button>
                <button class="button" type="submit" name="step" value="install">Install SupportDesk</button>
            </div>
        </form>
    @endif
</main>
</body>
</html>
