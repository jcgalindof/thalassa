#!/usr/bin/env python3
"""Verify the DreamHost destination and publish the three generated JSON files."""

from __future__ import annotations

import argparse
import json
import os
import stat
from pathlib import Path, PurePosixPath
from tempfile import TemporaryDirectory
from time import sleep
from urllib.request import Request, urlopen
from uuid import uuid4

import paramiko

from validate_weather_json import DATA, main as validate_json, timestamp


FILES = ("weather.cun.json", "weather.smn.cun.json", "sargazo.cun.json")
PUBLIC_HOST = "thalassa.cristobalgalindo.com"
PUBLIC_DATA = f"https://{PUBLIC_HOST}/data/"
MAX_FILE_BYTES = 4 * 1024 * 1024
SFTP_ENV = ("SFTP_HOST", "SFTP_USERNAME", "SFTP_PASSWORD", "SFTP_REMOTE_PATH", "SFTP_KNOWN_HOSTS")


def read_public(name: str) -> bytes:
    url = f"{PUBLIC_DATA}{name}?check={uuid4().hex}"
    request = Request(
        url,
        headers={
            "Accept": "application/json",
            "Cache-Control": "no-cache",
            "User-Agent": "Thalassa-GitHub-Actions/1.0",
        },
    )
    with urlopen(request, timeout=15) as response:
        if response.geturl() != url:
            raise ValueError(f"La URL pública de {name} redirige fuera de su destino previsto.")
        content = response.read(MAX_FILE_BYTES + 1)
    if len(content) > MAX_FILE_BYTES or not isinstance(json.loads(content), dict):
        raise ValueError(f"La URL pública de {name} no entregó un objeto JSON válido.")
    return content


def verify_destination(sftp: paramiko.SFTPClient) -> dict[str, bytes]:
    previous = {}
    for name in FILES:
        metadata = sftp.lstat(name)
        if not stat.S_ISREG(metadata.st_mode) or metadata.st_size > MAX_FILE_BYTES:
            raise ValueError(f"El destino de {name} debe ser un archivo regular.")
        with sftp.open(name, "rb") as stream:
            content = stream.read(MAX_FILE_BYTES + 1)
        if read_public(name) != content:
            raise ValueError(f"El archivo SFTP {name} difiere del publicado en el subdominio.")
        previous[name] = content
    return previous


def enter_data_directory(sftp: paramiko.SFTPClient, remote_path: str) -> None:
    sftp.chdir(remote_path)
    base = PurePosixPath(sftp.getcwd())
    if base.name == "data":
        return
    # DreamHost users can start at the website directory or their home directory.
    for candidate in (base / PUBLIC_HOST / "data", base / "data"):
        try:
            sftp.chdir(str(candidate))
            return
        except FileNotFoundError:
            continue
    raise ValueError("No encontré la carpeta data del subdominio dentro de SFTP_REMOTE_PATH.")


def put(sftp: paramiko.SFTPClient, name: str, content: bytes) -> None:
    with sftp.open(name, "wx") as stream:
        stream.write(content)
    sftp.chmod(name, 0o644)


def publish(sftp: paramiko.SFTPClient, previous: dict[str, bytes]) -> None:
    updated = {name: (DATA / name).read_bytes() for name in FILES}
    for name in FILES:
        date_field = "generated_at" if name == "weather.cun.json" else "retrieved_at"
        current_date = timestamp(json.loads(previous[name])[date_field])
        updated_date = timestamp(json.loads(updated[name])[date_field])
        if updated_date < current_date:
            raise ValueError(f"La actualización de {name} es anterior al archivo publicado.")
    changed = [name for name in FILES if updated[name] != previous[name]]
    run_id = uuid4().hex
    staged = {name: f".thalassa-{run_id}-{name}.new" for name in changed}
    backups = {name: f".thalassa-{run_id}-{name}.old" for name in changed}
    attempted = []
    preserve = set()

    try:
        for name in changed:
            put(sftp, staged[name], updated[name])
            put(sftp, backups[name], previous[name])
        for name in changed:
            attempted.append(name)
            sftp.posix_rename(staged[name], name)
        for name in FILES:
            for attempt in range(3):
                if read_public(name) == updated[name]:
                    break
                if attempt < 2:
                    sleep(3)
            else:
                raise ValueError(f"HTTPS todavía no sirve el JSON esperado para {name}.")
    except (OSError, ValueError, paramiko.SSHException):
        for name in reversed(attempted):
            try:
                sftp.posix_rename(backups[name], name)
            except (OSError, paramiko.SSHException):
                preserve.add(backups[name])
                print(f"No se pudo restaurar {name}. Respaldo en SFTP: {backups[name]}", flush=True)
        raise
    finally:
        for temporary in (*staged.values(), *backups.values()):
            if temporary in preserve:
                continue
            try:
                sftp.remove(temporary)
            except FileNotFoundError:
                pass
            except (OSError, paramiko.SSHException):
                print(f"No se pudo retirar un archivo temporal: {temporary}", flush=True)

    print(f"HTTPS verificado. JSON publicados con cambios: {len(changed)}.")


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("mode", choices=("check", "publish"))
    args = parser.parse_args()
    config = {name: os.environ.get(name, "") for name in SFTP_ENV}
    missing = [name for name, value in config.items() if not value.strip()]
    if missing:
        raise ValueError("Faltan secretos de GitHub Actions: " + ", ".join(missing))

    host = config["SFTP_HOST"].strip()
    remote_path = config["SFTP_REMOTE_PATH"].strip()
    if args.mode == "publish":
        validate_json()

    with TemporaryDirectory(prefix="thalassa-ssh-") as directory, paramiko.SSHClient() as ssh:
        host_keys = Path(directory) / "known_hosts"
        host_keys.write_text(config["SFTP_KNOWN_HOSTS"].strip() + "\n", encoding="utf-8")
        ssh.load_host_keys(str(host_keys))
        ssh.set_missing_host_key_policy(paramiko.RejectPolicy())
        if not ssh.get_host_keys().lookup(host):
            raise ValueError("SFTP_KNOWN_HOSTS debe contener una entrada que coincida con SFTP_HOST.")
        ssh.connect(
            hostname=host,
            port=22,
            username=config["SFTP_USERNAME"].strip(),
            password=config["SFTP_PASSWORD"],
            allow_agent=False,
            look_for_keys=False,
            timeout=15,
            banner_timeout=15,
            auth_timeout=15,
        )
        with ssh.open_sftp() as sftp:
            sftp.get_channel().settimeout(15)
            enter_data_directory(sftp, remote_path)
            previous = verify_destination(sftp)
            print("SFTP verificado. Los tres JSON remotos coinciden con el subdominio.", flush=True)
            if args.mode == "publish":
                publish(sftp, previous)


if __name__ == "__main__":
    try:
        main()
    except (OSError, ValueError, KeyError, TypeError, EOFError, paramiko.SSHException) as error:
        raise SystemExit(f"Despliegue SFTP: {error}") from None
