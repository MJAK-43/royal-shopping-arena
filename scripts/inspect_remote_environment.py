import argparse
import getpass
import sys

import paramiko


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("host")
    parser.add_argument("username")
    args = parser.parse_args()
    password = getpass.getpass("SSH password: ")
    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(
        hostname=args.host,
        username=args.username,
        password=password,
        timeout=15,
        banner_timeout=15,
        auth_timeout=15,
    )

    commands = [
        ("Operating system", "uname -a; cat /etc/os-release"),
        ("Plesk", "plesk version 2>/dev/null || true"),
        ("System PHP", "php -v 2>/dev/null || true; php -m 2>/dev/null | sort || true"),
        ("Plesk PHP handlers", "plesk bin php_handler --list 2>/dev/null || true"),
        ("Database clients", "mariadb --version 2>/dev/null || mysql --version 2>/dev/null || true"),
        ("Redis", "redis-server --version 2>/dev/null || true; systemctl is-active redis 2>/dev/null || systemctl is-active redis-server 2>/dev/null || true"),
        ("Node and Composer", "node --version 2>/dev/null || true; npm --version 2>/dev/null || true; composer --version 2>/dev/null || true"),
        ("Domain inventory", "plesk bin site --list 2>/dev/null || true"),
        ("Target domain", "plesk bin site --info christmas.inovixora.com 2>/dev/null || true"),
        ("Capacity", "df -h /; free -h"),
        ("Relevant services", "systemctl is-active mariadb 2>/dev/null || true; systemctl is-active nginx 2>/dev/null || true; systemctl is-active httpd 2>/dev/null || true"),
    ]

    for title, command in commands:
        print(f"\n## {title}")
        _, stdout, stderr = client.exec_command(command, timeout=30)
        output = stdout.read().decode("utf-8", errors="replace").strip()
        error = stderr.read().decode("utf-8", errors="replace").strip()
        if output:
            print(output)
        if error:
            print(error)

    client.close()
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
