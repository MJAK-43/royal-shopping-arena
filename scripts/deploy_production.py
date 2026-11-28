import argparse
import base64
import getpass
import io
import os
from pathlib import Path
import secrets
import shlex
import subprocess
import tarfile
import tempfile
import re
from datetime import datetime, timezone

import paramiko


DOMAIN = "christmas.inovixora.com"
PARENT_DOMAIN = "inovixora.com"
SUBDOMAIN = "christmas"
SYSTEM_USER = "inovixora.com_osj41sno7cl"
BASE_PATH = "/var/www/vhosts/inovixora.com/christmas.inovixora.com"
PHP = "/opt/plesk/php/8.3/bin/php"
DB_NAME = "rsa_christmas"
DB_USER = "rsa_christmas"
REVERB_PORT = 8095


def shell(value: str) -> str:
    return shlex.quote(value)


def parse_env(content: str) -> dict[str, str]:
    result: dict[str, str] = {}
    for line in content.splitlines():
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, value = line.split("=", 1)
        result[key] = value.strip().strip('"')
    return result


def build_env(existing: dict[str, str]) -> tuple[str, dict[str, str]]:
    values = {
        "APP_KEY": existing.get("APP_KEY") or "base64:" + base64.b64encode(secrets.token_bytes(32)).decode(),
        "DB_PASSWORD": existing.get("DB_PASSWORD") or secrets.token_urlsafe(36),
        "REVERB_APP_ID": existing.get("REVERB_APP_ID") or str(secrets.randbelow(900000) + 100000),
        "REVERB_APP_KEY": existing.get("REVERB_APP_KEY") or "rsa_" + secrets.token_urlsafe(24),
        "REVERB_APP_SECRET": existing.get("REVERB_APP_SECRET") or secrets.token_urlsafe(42),
    }
    content = f'''APP_NAME="Royal Shopping Arena"
APP_ENV=production
APP_KEY={values["APP_KEY"]}
APP_DEBUG=false
APP_URL=https://{DOMAIN}
APP_LOCALE=fr
APP_FALLBACK_LOCALE=fr
APP_FAKER_LOCALE=fr_FR
APP_MAINTENANCE_DRIVER=file
BCRYPT_ROUNDS=12
LOG_CHANNEL=stack
LOG_STACK=single
LOG_LEVEL=warning
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE={DB_NAME}
DB_USERNAME={DB_USER}
DB_PASSWORD={values["DB_PASSWORD"]}
SESSION_DRIVER=database
SESSION_LIFETIME=180
SESSION_ENCRYPT=true
SESSION_PATH=/
SESSION_DOMAIN={DOMAIN}
SESSION_SECURE_COOKIE=true
BROADCAST_CONNECTION=reverb
FILESYSTEM_DISK=local
PLAYER_PHOTOS_PATH={BASE_PATH}/shared/photos
QUEUE_CONNECTION=database
CACHE_STORE=database
CACHE_PREFIX=rsa_christmas_
MAIL_MAILER=log
MAIL_FROM_ADDRESS=noreply@{DOMAIN}
MAIL_FROM_NAME="Royal Shopping Arena"
REVERB_APP_ID={values["REVERB_APP_ID"]}
REVERB_APP_KEY={values["REVERB_APP_KEY"]}
REVERB_APP_SECRET={values["REVERB_APP_SECRET"]}
REVERB_HOST={DOMAIN}
REVERB_PORT=443
REVERB_SCHEME=https
REVERB_SERVER_HOST=127.0.0.1
REVERB_SERVER_PORT={REVERB_PORT}
REVERB_ALLOWED_ORIGINS={DOMAIN}
REVERB_SCALING_ENABLED=false
VITE_APP_NAME="Royal Shopping Arena"
VITE_REVERB_APP_KEY={values["REVERB_APP_KEY"]}
VITE_REVERB_HOST={DOMAIN}
VITE_REVERB_PORT=443
VITE_REVERB_SCHEME=https
'''
    return content, values


def create_archive(source: Path, destination: Path) -> None:
    excluded_roots = {".git", "node_modules", "vendor", "tests"}
    excluded_files = {".env", "database/database.sqlite"}
    with tarfile.open(destination, "w:gz") as archive:
        for path in source.rglob("*"):
            relative = path.relative_to(source)
            relative_posix = relative.as_posix()
            if relative.parts and relative.parts[0] in excluded_roots:
                continue
            if relative_posix in excluded_files or relative_posix.startswith("storage/logs/"):
                continue
            archive.add(path, arcname=relative_posix, recursive=False)


class Remote:
    def __init__(self, client: paramiko.SSHClient):
        self.client = client

    def run(self, command: str, input_data: str | None = None, timeout: int = 300, check: bool = True) -> str:
        stdin, stdout, stderr = self.client.exec_command(command, timeout=timeout)
        if input_data is not None:
            stdin.write(input_data)
            stdin.flush()
        stdin.channel.shutdown_write()
        output = stdout.read().decode("utf-8", errors="replace")
        error = stderr.read().decode("utf-8", errors="replace")
        status = stdout.channel.recv_exit_status()
        if check and status != 0:
            safe_command = re.sub(r"PSA_PASSWORD=[^;]+", "PSA_PASSWORD=[REDACTED]", command)
            raise RuntimeError(f"Remote command failed ({status}): {safe_command}\n{error or output}")
        return output.strip()


def upload_text(sftp: paramiko.SFTPClient, path: str, content: str, mode: int = 0o640) -> None:
    with sftp.open(path, "w") as handle:
        handle.write(content)
    sftp.chmod(path, mode)


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("host")
    parser.add_argument("username")
    args = parser.parse_args()
    ssh_password = getpass.getpass("SSH password: ")

    root = Path(__file__).resolve().parents[1]
    source = root / "src"
    commit = subprocess.check_output(["git", "rev-parse", "--short", "HEAD"], cwd=root, text=True).strip()
    release_id = datetime.now(timezone.utc).strftime("%Y%m%d%H%M%S") + f"-{commit}"

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(args.host, username=args.username, password=ssh_password, timeout=20, banner_timeout=20, auth_timeout=20)
    remote = Remote(client)

    domain_exists = bool(remote.run(f"plesk bin site --info {shell(DOMAIN)} 2>/dev/null || true"))
    if not domain_exists:
        remote.run(
            "plesk bin subdomain --create christmas -domain inovixora.com "
            "-www-root christmas.inovixora.com/current/public -php true "
            "-php_handler_id plesk-php83-fpm-dedicated -ssl true -ssl-redirect true "
            "-empty-document-root true"
        )

    remote.run(f"mkdir -p {shell(BASE_PATH + '/releases')} {shell(BASE_PATH + '/backups')}")
    # Players' photos live outside the releases, so that every deployment keeps them.
    remote.run(
        f"mkdir -p {shell(BASE_PATH + '/shared/photos')} && chown -R {shell(SYSTEM_USER + ':psacln')} {shell(BASE_PATH + '/shared')} "
        f"&& chmod 750 {shell(BASE_PATH + '/shared')} {shell(BASE_PATH + '/shared/photos')}"
    )
    existing_env = ""
    try:
        with client.open_sftp().open(BASE_PATH + "/current/.env", "r") as handle:
            existing_env = handle.read().decode("utf-8")
    except (FileNotFoundError, IOError):
        pass
    env_content, values = build_env(parse_env(existing_env))

    build_environment = os.environ.copy()
    build_environment.update({
        "VITE_APP_NAME": "Royal Shopping Arena",
        "VITE_REVERB_APP_KEY": values["REVERB_APP_KEY"],
        "VITE_REVERB_HOST": DOMAIN,
        "VITE_REVERB_PORT": "443",
        "VITE_REVERB_SCHEME": "https",
    })
    npm = "npm.cmd" if os.name == "nt" else "npm"
    subprocess.run([npm, "run", "build"], cwd=source, env=build_environment, check=True)

    with tempfile.TemporaryDirectory(prefix="royal-arena-") as temp_dir:
        archive_path = Path(temp_dir) / f"{release_id}.tar.gz"
        create_archive(source, archive_path)
        remote_archive = BASE_PATH + "/releases/" + archive_path.name
        sftp = client.open_sftp()
        sftp.put(str(archive_path), remote_archive)
        release_path = BASE_PATH + "/releases/" + release_id
        remote.run(f"mkdir -p {shell(release_path)} && tar -xzf {shell(remote_archive)} -C {shell(release_path)}")
        upload_text(sftp, release_path + "/.env", env_content, 0o640)

        database_exists = remote.run(
            f"plesk db -Ne \"SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME='{DB_NAME}'\"",
            check=False,
        ) == DB_NAME
        if not database_exists:
            remote.run(
                f"plesk bin database --create {shell(DB_NAME)} -domain {shell(PARENT_DOMAIN)} "
                "-type mysql -server localhost:3306 -charset utf8mb4 -collation utf8mb4_unicode_ci"
            )
        database_password = shell(values["DB_PASSWORD"])
        user_exists = bool(remote.run(f"plesk db -Ne \"SELECT User FROM mysql.user WHERE User='{DB_USER}' LIMIT 1\"", check=False))
        user_action = "--update-dbuser" if user_exists else "--create-dbuser"
        remote.run(
            f"export PSA_PASSWORD={database_password}; "
            f"plesk bin database {user_action} {shell(DB_USER)} -domain {shell(PARENT_DOMAIN)} -database {shell(DB_NAME)} "
            "-type mysql -server localhost:3306 -passwd ''; "
            "status=$?; unset PSA_PASSWORD; exit $status"
        )
        if existing_env:
            backup = BASE_PATH + "/backups/database-" + release_id + ".sql.gz"
            raw_backup = backup.removesuffix(".gz")
            remote.run(f"plesk bin database --download {shell(DB_NAME)} -dump-file {shell(raw_backup)} && gzip -9 {shell(raw_backup)}")

        composer = f"cd {shell(release_path)} && {PHP} /usr/local/psa/var/modules/composer/composer.phar install --no-dev --prefer-dist --no-interaction --optimize-autoloader"
        remote.run(composer, timeout=900)
        remote.run(f"mkdir -p {shell(release_path + '/storage/framework/cache')} {shell(release_path + '/storage/framework/sessions')} {shell(release_path + '/storage/framework/views')} {shell(release_path + '/storage/logs')} {shell(release_path + '/bootstrap/cache')}")
        artisan = f"cd {shell(release_path)} && {PHP} artisan"
        migration_command = " migrate --force" if existing_env else " migrate:fresh --force"
        remote.run(artisan + migration_command, timeout=300)
        remote.run(artisan + " db:seed --force", timeout=300)
        remote.run(artisan + " storage:link --force", timeout=120)
        remote.run(f"if [ -L {shell(release_path + '/public/storage')} ]; then rm {shell(release_path + '/public/storage')} && cd {shell(release_path + '/public')} && ln -s ../storage/app/public storage; fi")
        remote.run(artisan + " config:cache && " + PHP + " artisan view:cache", timeout=300)
        remote.run(f"chown -R {shell(SYSTEM_USER + ':psacln')} {shell(release_path)} && chmod -R u=rwX,g=rX,o= {shell(release_path)} && chmod -R ug=rwX {shell(release_path + '/storage')} {shell(release_path + '/bootstrap/cache')}")
        remote.run(f"chgrp psaserv {shell(release_path)} && chgrp -R psaserv {shell(release_path + '/public')} && chmod 750 {shell(release_path)} && find {shell(release_path + '/public')} -type d -exec chmod 750 {{}} + && find {shell(release_path + '/public')} -type f -exec chmod 640 {{}} +")
        remote.run(f"if [ -L {shell(release_path + '/public/storage')} ]; then chown -h {shell(SYSTEM_USER + ':psaserv')} {shell(release_path + '/public/storage')}; fi")

        current = BASE_PATH + "/current"
        relative_release = "releases/" + release_id
        remote.run(f"if [ -d {shell(current)} ] && [ ! -L {shell(current)} ]; then find {shell(current)} -mindepth 1 -delete; rmdir {shell(current)}; fi; cd {shell(BASE_PATH)} && ln -sfn {shell(relative_release)} current.new && mv -Tf current.new current && chown -h {shell(SYSTEM_USER + ':psaserv')} current")
        remote.run(
            "plesk bin subdomain --update christmas -domain inovixora.com "
            "-www-root christmas.inovixora.com/current/public -php true "
            "-php_handler_id plesk-php83-fpm-dedicated -ssl true -ssl-redirect true"
        )
        remote.run(f"placeholder={shell(current + '/public/index.html')}; if [ -f \"$placeholder\" ] && grep -Eqi 'Plesk|Web Server.s Default Page' \"$placeholder\"; then rm \"$placeholder\"; fi")

        nginx = f'''location /app {{
    proxy_pass http://127.0.0.1:{REVERB_PORT};
    proxy_http_version 1.1;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "Upgrade";
    proxy_set_header Host $host;
    proxy_read_timeout 70s;
}}
location /apps {{
    proxy_pass http://127.0.0.1:{REVERB_PORT};
    proxy_http_version 1.1;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "Upgrade";
    proxy_set_header Host $host;
    proxy_read_timeout 70s;
}}
'''
        nginx_path = f"/var/www/vhosts/system/{DOMAIN}/conf/vhost_nginx.conf"
        upload_text(sftp, nginx_path, nginx, 0o644)

        units = {
            "royal-arena-reverb.service": f'''[Unit]
Description=Royal Shopping Arena Reverb
After=network.target mariadb.service

[Service]
Type=simple
User={SYSTEM_USER}
Group=psacln
WorkingDirectory={current}
ExecStart={PHP} artisan reverb:start --host=127.0.0.1 --port={REVERB_PORT}
Restart=always
RestartSec=3
PrivateTmp=true

[Install]
WantedBy=multi-user.target
''',
            "royal-arena-queue.service": f'''[Unit]
Description=Royal Shopping Arena Queue Worker
After=network.target mariadb.service

[Service]
Type=simple
User={SYSTEM_USER}
Group=psacln
WorkingDirectory={current}
ExecStart={PHP} artisan queue:work --sleep=1 --tries=3 --timeout=90
Restart=always
RestartSec=3
PrivateTmp=true

[Install]
WantedBy=multi-user.target
''',
            "royal-arena-scheduler.service": f'''[Unit]
Description=Royal Shopping Arena Scheduler
After=network.target mariadb.service

[Service]
Type=simple
User={SYSTEM_USER}
Group=psacln
WorkingDirectory={current}
ExecStart={PHP} artisan schedule:work
Restart=always
RestartSec=3
PrivateTmp=true

[Install]
WantedBy=multi-user.target
''',
        }
        for name, content in units.items():
            upload_text(sftp, "/etc/systemd/system/" + name, content, 0o644)
        sftp.close()

        remote.run(f"plesk sbin httpdmng --reconfigure-domain {shell(DOMAIN)}", timeout=300)
        # Let's Encrypt allows only 5 certificates per week for the same domain: renew only when the
        # current certificate expires within 30 days, and never let a renewal failure abort the deploy.
        certificate_valid = remote.run(
            f"echo | openssl s_client -connect {shell(DOMAIN)}:443 -servername {shell(DOMAIN)} 2>/dev/null "
            "| openssl x509 -noout -checkend 2592000 >/dev/null && echo valid || echo renew",
            check=False,
        ) == "valid"
        if not certificate_valid:
            renewal = remote.run(f"plesk bin extension --exec letsencrypt cli.php -d {shell(DOMAIN)} -m inovixora@gmail.com || echo RENEWAL_FAILED", timeout=300, check=False)
            if "RENEWAL_FAILED" in renewal:
                print("WARNING certificate renewal failed; the current certificate is kept.")
        remote.run("systemctl daemon-reload && systemctl enable --now royal-arena-reverb royal-arena-queue royal-arena-scheduler", timeout=180)
        remote.run("systemctl stop royal-arena-scheduler", timeout=180)
        # A task killed by the stop keeps its "without overlapping" lock: clear the locks before restarting.
        remote.run(f"{artisan} schedule:clear-cache", timeout=120)
        remote.run("systemctl restart royal-arena-reverb royal-arena-queue royal-arena-scheduler", timeout=180)
        remote.run(f"rm -f {shell(remote_archive)}")

    health = remote.run(f"curl -fsS --max-time 20 https://{DOMAIN}/up")
    services = remote.run("systemctl is-active royal-arena-reverb royal-arena-queue royal-arena-scheduler")
    certificate = remote.run(f"curl -sSI --max-time 20 https://{DOMAIN}/ | head -1")
    print(f"DEPLOYED {release_id}")
    print(f"URL https://{DOMAIN}")
    print(f"HEALTH {health}")
    print("SERVICES " + ",".join(services.splitlines()))
    print(f"HTTPS {certificate}")
    client.close()
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
