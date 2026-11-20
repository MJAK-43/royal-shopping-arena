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
        f"newest=$(find {BASE}/releases -mindepth 1 -maxdepth 1 -type d "
        "-printf '%T@ %p\\n' 2>/dev/null | sort -nr | head -1 | cut -d' ' -f2-); "
        'printf "release=%s\\n" "$newest"; '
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
