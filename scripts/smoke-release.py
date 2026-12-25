#!/usr/bin/env python3
"""Exercise an exact release ZIP against disposable MariaDB service databases."""

import base64
import os
import secrets
import shutil
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request
import zipfile
from pathlib import Path

ARCHIVE = Path(os.environ["RELEASE_ZIP"]).resolve()
PORT = 9871
WEB = f"http://127.0.0.1:{PORT}"
CANONICAL = f"https://127.0.0.1:{PORT}"
DB_CONTAINER = os.environ["DB_CONTAINER"]
DB_PORT = os.environ["DB_PORT"]
SOURCE_DATABASE = os.environ.get("SOURCE_DATABASE", "supportdesk_install")
RESTORE_DATABASE = os.environ.get("RESTORE_DATABASE", "supportdesk_restore")
PREVIOUS_ZIP = os.environ.get("PREVIOUS_RELEASE_ZIP")
PASSWORD = secrets.token_hex(16)
SECRET = secrets.token_hex(32)
PNG = base64.b64decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jLZsAAAAASUVORK5CYII=")


class Browser:
    def __init__(self):
        self.cookies = {}

    def request(self, path, fields=None, *, expected=200, upload=None):
        headers = {"Accept": "application/json", "Cookie": "; ".join(f"{k}={v}" for k, v in self.cookies.items())}
        body = None
        if fields is not None:
            headers["Origin"] = CANONICAL
            if upload is None:
                headers["Content-Type"] = "application/x-www-form-urlencoded"
                body = urllib.parse.urlencode(fields).encode()
            else:
                boundary = secrets.token_hex(16)
                headers["Content-Type"] = f"multipart/form-data; boundary={boundary}"
                parts = [f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n'.encode() for key, value in fields.items()]
                parts += [
                    f'--{boundary}\r\nContent-Disposition: form-data; name="attachments[]"; filename="example.png"\r\nContent-Type: image/png\r\n\r\n'.encode(),
                    upload, f"\r\n--{boundary}--\r\n".encode(),
                ]
                body = b"".join(parts)
        request = urllib.request.Request(WEB + path, data=body, headers=headers)
        try:
            response = urllib.request.build_opener(NoRedirect).open(request, timeout=25)
        except urllib.error.HTTPError as error:
            response = error
        result = response.read()
        for cookie in response.headers.get_all("Set-Cookie", []):
            name, value = cookie.split(";", 1)[0].split("=", 1)
            self.cookies[name] = value
        assert response.status == expected, (path, response.status, result[:500])
        return response.headers, result


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


def token(page):
    import re
    match = re.search(rb'name="_token" value="([^"]+)"', page)
    assert match, "Missing form token"
    return match.group(1).decode()


def mariadb(*args, **options):
    return subprocess.run(["docker", "exec", "-i", DB_CONTAINER, *args], check=True, **options)


def boot(directory, php_router):
    process = subprocess.Popen(["php", "-S", f"127.0.0.1:{PORT}", "-t", "public", str(php_router)], cwd=directory)
    for _ in range(30):
        try:
            Browser().request("/up")
            return process
        except urllib.error.URLError:
            if process.poll() is not None:
                raise
            time.sleep(0.25)
    process.terminate()
    raise RuntimeError("Release did not start")


def login(email):
    browser = Browser()
    _, page = browser.request("/login")
    headers, _ = browser.request("/login", {"email": email, "password": PASSWORD, "_token": token(page)}, expected=200)
    assert any("; secure" in cookie.lower() for cookie in headers.get_all("Set-Cookie", [])), "Missing secure cookie"
    return browser


def main():
    with tempfile.TemporaryDirectory() as temporary:
        folder = Path(temporary)
        source = folder / "source"
        restore = folder / "restore"
        archive = zipfile.ZipFile(ARCHIVE)
        names = set(archive.namelist())
        assert not ({".env", "auth.json", "public/hot"} & names)
        assert not any(name.startswith((".git/", "tests/", "node_modules/", "storage/logs/laravel")) for name in names)
        assert {"vendor/autoload.php", "public/build/manifest.json", "public/.htaccess"} <= names
        if PREVIOUS_ZIP:
            with zipfile.ZipFile(PREVIOUS_ZIP) as baseline:
                baseline.extractall(source)
        else:
            archive.extractall(source)
        router = folder / "https-test-router.php"
        router.write_text("""<?php
$_SERVER['HTTPS'] = 'on';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path !== '/' && is_file(getcwd().'/public'.$path)) { return false; }
require getcwd().'/public/index.php';
""")
        scanner = folder / "fixture-scanner"
        scanner.write_text("#!/bin/sh\nexit 0\n")
        scanner.chmod(0o700)

        process = boot(source, router)
        try:
            installer = Browser()
            installer.request("/install", expected=404)
            (source / "storage/app/supportdesk-setup-secret").write_text(SECRET)
            installer.request("/install")
            installer.request("/install", {"setup_secret": "wrong"}, expected=404)
            fields = {
                "setup_secret": SECRET, "url": CANONICAL, "driver": "mariadb", "host": "127.0.0.1",
                "port": DB_PORT, "database": SOURCE_DATABASE, "username": "supportdesk", "db_password": "ci-only",
                "name": "Example Owner", "email": "owner@example.test", "workspace": "Example Support", "slug": "example",
                "password": PASSWORD, "step": "preflight",
            }
            _, page = installer.request("/install", dict(fields, db_password="wrong"), expected=422)
            assert not (source / ".env").exists()
            mariadb("mariadb", "-uroot", "-pci-root", SOURCE_DATABASE, "-e",
                    "CREATE TABLE unrelated_data (id INT); INSERT INTO unrelated_data VALUES (1);")
            installer.request("/install", fields, expected=422)
            unchanged = mariadb("mariadb", "-uroot", "-pci-root", "-NB", SOURCE_DATABASE, "-e",
                                "SELECT COUNT(*) FROM unrelated_data;", capture_output=True).stdout
            assert unchanged.strip() == b"1"
            mariadb("mariadb", "-uroot", "-pci-root", SOURCE_DATABASE, "-e", "DROP TABLE unrelated_data;")
            _, page = installer.request("/install", fields)
            assert b"Preflight passed" in page and not (source / ".env").exists(), page[:500]
            _, page = installer.request("/install", dict(fields, step="install"))
            assert b"SupportDesk is installed." in page
            assert not (source / "storage/app/supportdesk-setup-secret").exists()
            installer.request("/install", expected=404)
            for path in ["/.env", "/composer.json", "/storage/logs/laravel.log", "/.git/config"]:
                installer.request(path, expected=404)

            env_path = source / ".env"
            with env_path.open("a") as env:
                env.write(f'SUPPORTDESK_CLAMAV_BINARY="{scanner}"\n')
            # Mail verification itself is covered in PortalTest. Mark the disposable owner verified.
            mariadb("mariadb", "-uroot", "-pci-root", SOURCE_DATABASE, "-e",
                    "UPDATE users SET email_verified_at = CURRENT_TIMESTAMP;")
            owner = login("owner@example.test")
            _, page = owner.request("/portal/example/tickets/new")
            assert b"Attachments" in page
            headers, _ = owner.request("/portal/example/tickets", {
                "_token": token(page), "department_id": "1", "subject": "Restore this ticket", "body": "Backup smoke message.",
                "request_key": "ef847c50-6000-4e62-aec7-acb0c964ca44",
            }, expected=303, upload=PNG)
            detail = urllib.parse.urlsplit(headers["Location"]).path
            _, page = owner.request(detail)
            assert b"Backup smoke message." in page and b"example.png" in page
            file_headers, contents = owner.request("/files/1")
            assert contents == PNG and "attachment" in file_headers["Content-Disposition"]
        finally:
            process.terminate()
            process.wait(timeout=5)

        archive.extractall(restore)
        shutil.copy2(source / ".env", restore / ".env")
        restore_env = restore / ".env"
        restore_env.write_text(restore_env.read_text().replace(SOURCE_DATABASE, RESTORE_DATABASE))
        shutil.copytree(source / "storage/app/private", restore / "storage/app/private", dirs_exist_ok=True)
        dump = mariadb("mariadb-dump", "-uroot", "-pci-root", SOURCE_DATABASE, capture_output=True).stdout
        mariadb("mariadb", "-uroot", "-pci-root", RESTORE_DATABASE, input=dump)

        started = time.monotonic()
        subprocess.run(["php", "artisan", "migrate", "--force"], cwd=restore, check=True)
        process = boot(restore, router)
        try:
            owner = login("owner@example.test")
            assert b"Backup smoke message." in owner.request(detail)[1]
            assert owner.request("/files/1")[1] == PNG
            _, queue = owner.request("/w/example/tickets?q=Restore+this+ticket&sort=priority")
            assert b"Restore this ticket" in queue
            _, staff_ticket = owner.request("/w/example/tickets/1")
            owner.request("/w/example/tickets/1/priority", {
                "_token": token(staff_ticket), "_method": "PATCH", "from_priority": "normal", "priority": "urgent",
            }, expected=303)
            _, urgent_queue = owner.request("/w/example/tickets?priority=urgent")
            assert b"Restore this ticket" in urgent_queue
            assert b"No pending or failed delivery" in owner.request("/w/example/settings/deliveries")[1]
            assert b"First-response deadline" not in owner.request("/w/example/tickets/1")[1]
            _, sla_settings = owner.request("/w/example/settings/first-response")
            owner.request("/w/example/settings/first-response/1", {
                "_token": token(sla_settings), "_method": "PATCH", "opening_priority": "high", "hours[high]": "1",
            }, expected=303)
            _, opening_form = owner.request("/portal/example/tickets/new")
            owner.request("/portal/example/tickets", {
                "_token": token(opening_form), "department_id": "1", "subject": "New tracked request",
                "body": "Track the first response.", "request_key": "4ea06c7b-d7b6-4ee0-a2ae-a6b5083bcbdf",
            }, expected=303)
            _, due_queue = owner.request("/w/example/tickets?sla=due_soon&sort=deadline")
            assert b"New tracked request" in due_queue and b"Restore this ticket" not in due_queue
            _, tracked_ticket = owner.request("/w/example/tickets/2")
            assert b"First-response deadline" in tracked_ticket
            owner.request("/w/example/tickets/2/replies", {
                "_token": token(tracked_ticket), "request_key": "a1135af1-a603-4512-9cf5-098e03bd664d",
                "body": "Thanks for opening the request.", "confirm_public": "1",
            }, expected=303)
            assert b"Answered on time" in owner.request("/w/example/tickets/2")[1]
            operation = "upgrade from v0.2.0" if PREVIOUS_ZIP else "fresh ZIP install and restore"
            print(f"Verified {operation}, preserved sign-in and private file, and tracked a new deadline in {time.monotonic() - started:.1f}s.")
        finally:
            process.terminate()
            process.wait(timeout=5)


if __name__ == "__main__":
    main()
