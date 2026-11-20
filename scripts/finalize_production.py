import argparse
import getpass

import paramiko


DOMAIN = "christmas.inovixora.com"
BASE = "/var/www/vhosts/inovixora.com/christmas.inovixora.com"


def run(client: paramiko.SSHClient, command: str, timeout: int = 300) -> str:
    _, stdout, stderr = client.exec_command(command, timeout=timeout)
    output = stdout.read().decode(errors="replace")
    error = stderr.read().decode(errors="replace")
    status = stdout.channel.recv_exit_status()
    if status != 0:
        raise RuntimeError(error or output)
    return output.strip()


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("host")
    parser.add_argument("username")
    args = parser.parse_args()
    password = getpass.getpass("SSH password: ")

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(args.host, username=args.username, password=password, timeout=15)

    run(
        client,
        f"cd {BASE} && target=$(readlink -f current) && "
        "test -f \"$target/artisan\" && "
        "ln -sfn \"releases/$(basename \"$target\")\" current.new && "
        "mv -Tf current.new current && "
        "chown -h inovixora.com_osj41sno7cl:psaserv current",
    )
    run(
        client,
        f"target=$(readlink -f {BASE}/current) && "
        "if [ -L \"$target/public/storage\" ]; then "
        "rm \"$target/public/storage\" && cd \"$target/public\" && ln -s ../storage/app/public storage; fi && "
        "chgrp psaserv \"$target\" && chgrp -R psaserv \"$target/public\" && "
        "chmod 750 \"$target\" && "
        "find \"$target/public\" -type d -exec chmod 750 {} + && "
        "find \"$target/public\" -type f -exec chmod 640 {} + && "
        "if [ -L \"$target/public/storage\" ]; then "
        "chown -h inovixora.com_osj41sno7cl:psaserv \"$target/public/storage\"; fi",
    )
    run(
        client,
        "plesk bin subdomain --update christmas -domain inovixora.com "
        "-www-root christmas.inovixora.com/current/public -php true "
        "-php_handler_id plesk-php83-fpm-dedicated -ssl true -ssl-redirect true",
    )
    run(
        client,
        f"placeholder={BASE}/current/public/index.html; "
        "if [ -f \"$placeholder\" ] && "
        "grep -Eqi 'Plesk|Web Server.s Default Page' \"$placeholder\"; then "
        "rm \"$placeholder\"; fi",
    )
    run(client, f"plesk sbin httpdmng --reconfigure-domain {DOMAIN}")
    run(client, f"curl -sS --max-time 20 -o /dev/null https://{DOMAIN}/")
    run(client, "systemctl daemon-reload")
    run(client, "systemctl enable --now royal-arena-reverb royal-arena-queue royal-arena-scheduler")
    run(client, "systemctl restart royal-arena-reverb royal-arena-queue royal-arena-scheduler")

    health = run(client, f"curl -fsS --max-time 20 https://{DOMAIN}/up")
    services = run(client, "systemctl is-active royal-arena-reverb royal-arena-queue royal-arena-scheduler")
    status = run(client, f"curl -sSI --max-time 20 https://{DOMAIN}/ | head -1")
    print(f"HEALTH {health}")
    print("SERVICES " + ",".join(services.splitlines()))
    print(f"HTTPS {status}")
    client.close()
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
