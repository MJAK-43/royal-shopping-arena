import argparse
import getpass

import paramiko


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
        ("Parent subscription", "plesk bin subscription --info inovixora.com 2>/dev/null | sed -n '1,80p'"),
        ("Subdomain CLI", "plesk bin subdomain --help 2>&1 | sed -n '1,120p'"),
        ("Target DNS", "dig +short christmas.inovixora.com A; dig +short inovixora.com A"),
        ("Runtime", "/opt/plesk/php/8.3/bin/php -v; /opt/plesk/php/8.3/bin/php -m | egrep 'bcmath|ctype|curl|dom|fileinfo|mbstring|openssl|pdo|tokenizer|xml|zip' | sort"),
        ("Tools", "command -v composer || true; file /usr/local/bin/composer 2>/dev/null || true; head -3 /usr/local/bin/composer 2>/dev/null || true; command -v node || true; command -v npm || true; find /opt/plesk -maxdepth 4 -name composer -type f 2>/dev/null | head"),
        ("SSL extensions", "plesk bin extension --list 2>/dev/null | egrep -i 'letsencrypt|ssl' || true"),
        ("Let's Encrypt CLI", "plesk bin extension --exec letsencrypt cli.php --help 2>&1 | sed -n '1,120p'"),
        ("Plesk contact", "plesk bin admin --info 2>/dev/null | egrep 'Email|email' | head -1"),
        ("Database CLI", "plesk bin database --help 2>&1 | sed -n '1,180p'"),
        ("Free ports", "ss -lnt | egrep ':8095 |:8096 ' || true"),
        ("Target paths", "test -e /var/www/vhosts/inovixora.com/christmas.inovixora.com && ls -ld /var/www/vhosts/inovixora.com/christmas.inovixora.com || true; test -e /var/www/vhosts/christmas.inovixora.com && ls -ld /var/www/vhosts/christmas.inovixora.com || true"),
        ("Prepared release", "find /var/www/vhosts/inovixora.com/christmas.inovixora.com/releases -maxdepth 2 -name composer.json -o -name autoload.php 2>/dev/null | tail -10"),
        ("Target database grants", "plesk db -Ne \"SELECT User,Host FROM mysql.user WHERE User LIKE '%rsa%'; SELECT Db,User,Host FROM mysql.db WHERE Db='rsa_christmas'\" 2>/dev/null"),
    ]
    for title, command in commands:
        print(f"\n## {title}")
        _, stdout, stderr = client.exec_command(command, timeout=30)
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
