import argparse
import getpass
import re
import shlex

import paramiko


BASE = "/var/www/vhosts/inovixora.com/christmas.inovixora.com/current"
PHP = "/opt/plesk/php/8.3/bin/php"


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("host")
    parser.add_argument("username")
    parser.add_argument("email")
    parser.add_argument("--name", default="Inovixora")
    args = parser.parse_args()

    ssh_password = getpass.getpass("SSH password: ")
    admin_password = getpass.getpass("Admin password: ")

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(args.host, username=args.username, password=ssh_password, timeout=20)

    command = (
        f"cd {shlex.quote(BASE)} && {PHP} artisan admin:create "
        f"{shlex.quote(args.email)} --name={shlex.quote(args.name)} --no-ansi"
    )
    stdin, stdout, _ = client.exec_command(command, get_pty=True, timeout=60)

    output = ""
    while "Mot de passe" not in output and not stdout.channel.exit_status_ready():
        if stdout.channel.recv_ready():
            output += stdout.channel.recv(4096).decode(errors="replace")

    stdin.write(admin_password + "\n")
    stdin.flush()
    stdin.channel.shutdown_write()

    while not stdout.channel.exit_status_ready():
        if stdout.channel.recv_ready():
            output += stdout.channel.recv(4096).decode(errors="replace")

    while stdout.channel.recv_ready():
        output += stdout.channel.recv(4096).decode(errors="replace")

    status = stdout.channel.recv_exit_status()
    client.close()

    clean_output = re.sub(r"\x1b\[[0-9;?]*[ -/]*[@-~]", "", output).strip()
    if clean_output:
        print(clean_output)
    return status


if __name__ == "__main__":
    raise SystemExit(main())
