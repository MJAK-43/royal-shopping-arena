import argparse
import getpass

import paramiko


BASE = "/var/www/vhosts/inovixora.com/christmas.inovixora.com"


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("host")
    parser.add_argument("username")
    args = parser.parse_args()
    password = getpass.getpass("SSH password: ")

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(args.host, username=args.username, password=password, timeout=15)
    command = (
        "printf 'subdomain info:\\n'; "
        "plesk bin subdomain --info christmas -domain inovixora.com 2>&1; "
        "printf '\\nwww-root help:\\n'; "
        "plesk bin subdomain --help 2>&1 | grep -A3 -B3 -- '-www-root'; "
        "printf '\\npsa hosting rows:\\n'; "
        "plesk db -Ne \"SELECT d.name,h.www_root,h.php_handler_id FROM domains d LEFT JOIN hosting h ON h.dom_id=d.id WHERE d.name IN ('inovixora.com','christmas.inovixora.com')\" 2>&1; "
        "printf '\\nsystem user home:\\n'; "
        "plesk db -Ne \"SELECT login,home FROM sys_users WHERE login='inovixora.com_osj41sno7cl'\" 2>&1; "
        "printf '\\ncurrent link:\\n'; "
        f"ls -ld {BASE}/current; readlink -f {BASE}/current; "
        f"printf '\\npath permissions:\\n'; namei -l {BASE}/current/public/index.php; "
        f"printf '\\nhttps response:\\n'; curl -ksSI --max-time 20 https://christmas.inovixora.com/up | head -12; "
        "printf '\\nweb errors:\\n'; "
        "tail -30 /var/www/vhosts/system/christmas.inovixora.com/logs/proxy_error_log 2>/dev/null || true; "
        "tail -30 /var/www/vhosts/system/christmas.inovixora.com/logs/error_log 2>/dev/null || true; "
        f"newest=$(find {BASE}/releases -mindepth 1 -maxdepth 1 -type d "
        "-printf '%T@ %p\\n' 2>/dev/null | sort -nr | head -1 | cut -d' ' -f2-); "
        'printf "\\nnewest release=%s\\n" "$newest"; '
        'log="$newest/storage/logs/laravel.log"; '
        'test -f "$log" && { grep -n "production.ERROR" "$log" | tail -5; '
        'printf "\\nfirst log lines:\\n"; sed -n "1,15p" "$log"; } || true'
    )
    _, stdout, stderr = client.exec_command(command, timeout=30)
    print(stdout.read().decode(errors="replace").strip())
    error = stderr.read().decode(errors="replace").strip()
    if error:
        print(error)
    client.close()
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
