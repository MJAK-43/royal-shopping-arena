import argparse
import getpass

import paramiko


DOMAIN = "christmas.inovixora.com"
BASE = "/var/www/vhosts/inovixora.com/christmas.inovixora.com"
PHP = "/opt/plesk/php/8.3/bin/php"


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("host")
    parser.add_argument("username")
    args = parser.parse_args()
    password = getpass.getpass("SSH password: ")

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(args.host, username=args.username, password=password, timeout=15)

    commands = [
        ("Layout", f"ls -la {BASE}; printf '\\nreleases:\\n'; ls -lat {BASE}/releases 2>/dev/null | head -12"),
        ("Newest release", f"newest=$(find {BASE}/releases -mindepth 1 -maxdepth 1 -type d -printf '%T@ %p\\n' 2>/dev/null | sort -nr | head -1 | cut -d' ' -f2-); printf 'path=%s\\n' \"$newest\"; test -n \"$newest\" && ls -la \"$newest\" | head -25; test -f \"$newest/artisan\" && echo artisan=present || true"),
        ("Newest Laravel log", f"newest=$(find {BASE}/releases -mindepth 1 -maxdepth 1 -type d -printf '%T@ %p\\n' 2>/dev/null | sort -nr | head -1 | cut -d' ' -f2-); test -n \"$newest\" && find \"$newest/storage/logs\" -type f -maxdepth 1 -print -exec tail -40 {{}} \\; 2>/dev/null || true"),
        ("Newest Laravel errors", f"newest=$(find {BASE}/releases -mindepth 1 -maxdepth 1 -type d -printf '%T@ %p\\n' 2>/dev/null | sort -nr | head -1 | cut -d' ' -f2-); log=\"$newest/storage/logs/laravel.log\"; test -f \"$log\" && {{ grep -n 'production.ERROR' \"$log\" | tail -8; sed -n '1,18p' \"$log\"; }} || true"),
        ("Release", f"readlink -f {BASE}/current 2>/dev/null || true"),
        ("HTTPS health", f"curl -fsS --max-time 20 https://{DOMAIN}/up 2>&1 || true"),
        ("HTTP statuses", f"for p in / /join /manifest.webmanifest /sw.js; do printf '%s ' \"$p\"; curl -sS -o /dev/null -w '%{{http_code}}\\n' --max-time 20 https://{DOMAIN}$p || true; done"),
        ("Services", "systemctl is-active royal-arena-reverb royal-arena-queue royal-arena-scheduler 2>&1 || true"),
        ("Failed services", "systemctl --failed --no-legend --plain | grep royal-arena || true"),
        ("Migrations", f"cd {BASE}/current 2>/dev/null && {PHP} artisan migrate:status --no-ansi 2>&1 | tail -12 || true"),
        ("Certificate", f"echo | openssl s_client -servername {DOMAIN} -connect {DOMAIN}:443 2>/dev/null | openssl x509 -noout -subject -issuer -dates 2>&1 || true"),
        ("Recent service errors", "journalctl -u royal-arena-reverb -u royal-arena-queue -u royal-arena-scheduler -p err -n 20 --no-pager 2>&1 || true"),
    ]

    for title, command in commands:
        print(f"\n## {title}")
        _, stdout, stderr = client.exec_command(command, timeout=45)
        output = stdout.read().decode(errors="replace").strip()
        error = stderr.read().decode(errors="replace").strip()
        if output:
            print(output)
        if error:
            print(error)

    client.close()
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
