#!/usr/bin/env python3
"""Deploy por FTP a InfinityFree con reintentos y manifiesto propio.

Reemplaza a FTP-Deploy-Action, que perdia la conexion a mitad de la subida y
borraba su archivo de estado. Este script:
  - Sube solo los archivos que cambiaron (comparando sha256 contra un
    manifiesto guardado en el servidor: /htdocs/.deploy-manifest.json).
  - Reintenta y reconecta por cada archivo.
  - Borra en el servidor los archivos que ya no existen en el repo.
  - En la primera corrida (sin manifiesto) usa git diff contra una base para
    subir solo lo cambiado y luego guarda el manifiesto completo.
  - DEPLOY_FORCE_ALL=1 fuerza la subida de todos los archivos.
"""

import ftplib
import hashlib
import io
import json
import os
import posixpath
import subprocess
import sys
import time
from pathlib import Path

FTP_HOST = os.environ.get("FTP_SERVER", "").strip()
FTP_USER = os.environ.get("FTP_USERNAME", "").strip()
FTP_PASS = os.environ.get("FTP_PASSWORD", "")
FTP_PORT = int(os.environ.get("FTP_PORT", "21"))
REMOTE_ROOT = "/htdocs"
MANIFEST_REMOTE = REMOTE_ROOT + "/.deploy-manifest.json"
FALLBACK_BASE = os.environ.get("DEPLOY_FALLBACK_BASE", "").strip()
FORCE_ALL = os.environ.get("DEPLOY_FORCE_ALL", "").strip().lower() in (
    "1",
    "true",
    "yes",
    "on",
)
REPO_ROOT = Path(__file__).resolve().parents[2]

MAX_ATTEMPTS = 4
TIMEOUT = 45
EXCLUDED_DIRS = {".github", "node_modules", "android-apk"}


def log(msg):
    print(msg, flush=True)


def is_excluded_path(rel):
    rel = rel.replace("\\", "/")
    parts = rel.split("/")
    if not parts:
        return True
    if parts[0].startswith(".git"):
        return True
    for p in parts[:-1]:
        if p.startswith(".git") or p in EXCLUDED_DIRS:
            return True
    name = parts[-1]
    if name.startswith(".git"):
        return True
    if name.endswith(".psd"):
        return True
    if name.startswith(".deploy-") or name.startswith(".ftp-deploy-sync-state"):
        return True
    return False


def collect_local_files():
    files = {}
    for dirpath, dirnames, filenames in os.walk(REPO_ROOT):
        dirnames[:] = [
            d
            for d in dirnames
            if not d.startswith(".git") and d not in EXCLUDED_DIRS
        ]
        for fn in filenames:
            full = os.path.join(dirpath, fn)
            rel = os.path.relpath(full, REPO_ROOT).replace(os.sep, "/")
            if is_excluded_path(rel):
                continue
            files[rel] = Path(full)
    return files


def sha256_file(path):
    h = hashlib.sha256()
    with open(path, "rb") as f:
        for chunk in iter(lambda: f.read(1024 * 1024), b""):
            h.update(chunk)
    return h.hexdigest()


class Ftp:
    def __init__(self):
        self.conn = None
        self.made_dirs = set()

    def connect(self):
        conn = ftplib.FTP_TLS(timeout=TIMEOUT)
        conn.encoding = "utf-8"
        conn.connect(FTP_HOST, FTP_PORT)
        conn.login(FTP_USER, FTP_PASS)
        conn.prot_p()
        self.conn = conn
        self.made_dirs = set()
        log("Conectado al servidor FTP.")

    def ensure(self):
        if self.conn is None:
            self.connect()
            return
        try:
            self.conn.voidcmd("NOOP")
        except Exception:
            log("Conexion FTP perdida; reconectando...")
            self.close()
            self.connect()

    def close(self):
        if self.conn is not None:
            try:
                self.conn.quit()
            except Exception:
                try:
                    self.conn.close()
                except Exception:
                    pass
        self.conn = None

    def retry(self, fn, desc, attempts=MAX_ATTEMPTS):
        last = None
        for i in range(1, attempts + 1):
            try:
                self.ensure()
                return fn()
            except Exception as e:
                last = e
                log(f"  intento {i}/{attempts} fallo en {desc}: {e!r}")
                self.close()
                if i < attempts:
                    time.sleep(min(2 * i, 8))
        raise last


def make_dirs(client, path):
    parts = [p for p in path.split("/") if p]
    cur = ""
    for p in parts:
        cur += "/" + p
        if cur in client.made_dirs:
            continue
        try:
            client.conn.mkd(cur)
        except ftplib.error_perm:
            pass
        client.made_dirs.add(cur)


def upload_file(client, local_path, rel):
    remote_path = posixpath.join(REMOTE_ROOT, rel)
    data = local_path.read_bytes()

    def op():
        make_dirs(client, posixpath.dirname(remote_path))
        client.conn.storbinary(f"STOR {remote_path}", io.BytesIO(data))
        try:
            size = client.conn.size(remote_path)
            if size is not None and int(size) != len(data):
                raise IOError(f"tamano remoto {size} != {len(data)}")
        except ftplib.error_perm:
            pass

    client.retry(op, rel)


def load_manifest(client):
    buf = io.BytesIO()

    def op():
        buf.seek(0)
        buf.truncate(0)
        client.conn.retrbinary(f"RETR {MANIFEST_REMOTE}", buf.write)

    try:
        client.retry(op, "descargar manifiesto", attempts=2)
    except ftplib.error_perm as e:
        if str(e)[:3] == "550":
            log("No existe manifiesto en el servidor (primera vez con este metodo).")
            return None
        log(f"Aviso: no se pudo descargar el manifiesto: {e!r}")
        return None
    except Exception as e:
        log(f"Aviso: no se pudo descargar el manifiesto: {e!r}")
        return None
    try:
        data = json.loads(buf.getvalue().decode("utf-8"))
        files = data.get("files", {})
        if not isinstance(files, dict) or not files:
            return None
        return files
    except Exception as e:
        log(f"Aviso: manifiesto invalido: {e!r}")
        return None


def list_remote(client):
    result = {}

    def op():
        result.clear()

        def walk(path):
            entries = list(client.conn.mlsd(path, facts=["type", "size"]))
            for name, facts in entries:
                if name in (".", ".."):
                    continue
                t = facts.get("type")
                full = posixpath.join(path, name)
                if t == "dir":
                    walk(full)
                elif t == "file":
                    if full.startswith(REMOTE_ROOT + "/"):
                        rel = full[len(REMOTE_ROOT) + 1:]
                    else:
                        rel = full.lstrip("/")
                    if rel.startswith(".deploy-") or rel.startswith(".ftp-deploy-sync-state"):
                        continue
                    try:
                        result[rel] = int(facts.get("size", 0) or 0)
                    except ValueError:
                        result[rel] = 0

        walk(REMOTE_ROOT)

    try:
        client.retry(op, "listado remoto")
        return dict(result)
    except Exception as e:
        log(f"Aviso: no se pudo listar el servidor remoto: {e!r}")
        return None


def git_changed_from_base(base):
    changed = set()
    deleted = set()
    try:
        out = subprocess.run(
            [
                "git",
                "-C",
                str(REPO_ROOT),
                "diff",
                "--name-status",
                "--diff-filter=ACMRDT",
                base,
                "HEAD",
            ],
            capture_output=True,
            text=True,
            check=True,
        ).stdout
    except Exception as e:
        log(f"Aviso: no se pudo usar git diff contra {base}: {e!r}")
        return None, None
    for line in out.splitlines():
        if not line.strip():
            continue
        parts = line.split("\t")
        status = parts[0]
        if status.startswith(("R", "C")):
            rel = parts[-1]
        else:
            rel = parts[1]
        rel = rel.replace("\\", "/")
        if is_excluded_path(rel):
            continue
        if status.startswith("D"):
            deleted.add(rel)
        else:
            changed.add(rel)
    return changed, deleted


def main():
    if not FTP_HOST or not FTP_USER or not FTP_PASS:
        log("ERROR: faltan secretos FTP_SERVER, FTP_USERNAME o FTP_PASSWORD.")
        return 1

    log("Recopilando archivos locales...")
    local_files = collect_local_files()
    log(f"Archivos locales a desplegar: {len(local_files)}")
    local_hashes = {rel: sha256_file(path) for rel, path in local_files.items()}
    local_sizes = {rel: path.stat().st_size for rel, path in local_files.items()}

    client = Ftp()
    client.connect()
    try:
        manifest = load_manifest(client)
        remote_sizes = list_remote(client)
        if remote_sizes is not None:
            log(f"Archivos en el servidor remoto: {len(remote_sizes)}")

        changed = set()
        deleted = set()

        if FORCE_ALL:
            log("Modo forzado: se subiran todos los archivos.")
            changed = set(local_files.keys())
        elif manifest is not None:
            log(f"Usando manifiesto ({len(manifest)} archivos).")
            for rel, h in local_hashes.items():
                old = manifest.get(rel)
                if (
                    not old
                    or old.get("sha256") != h
                    or int(old.get("size", -1)) != local_sizes[rel]
                ):
                    changed.add(rel)
            for rel in manifest.keys():
                if rel not in local_files:
                    deleted.add(rel)
        elif FALLBACK_BASE:
            log(f"Sin manifiesto: usando git diff contra {FALLBACK_BASE}.")
            gchanged, gdeleted = git_changed_from_base(FALLBACK_BASE)
            if gchanged is None:
                log("No se pudo obtener el diff; se subiran todos los archivos.")
                changed = set(local_files.keys())
            else:
                changed = {r for r in gchanged if r in local_files}
                deleted = set(gdeleted)
        else:
            log("Sin manifiesto ni base de respaldo: se subiran todos los archivos.")
            changed = set(local_files.keys())

        changed = sorted(r for r in changed if not is_excluded_path(r))
        deleted = sorted(r for r in deleted if not is_excluded_path(r))
        log(f"Archivos a subir: {len(changed)}; a borrar: {len(deleted)}")

        failures = 0
        for idx, rel in enumerate(changed, 1):
            try:
                upload_file(client, local_files[rel], rel)
                if idx <= 20 or idx % 25 == 0 or idx == len(changed):
                    log(f"[{idx}/{len(changed)}] subido {rel}")
            except Exception as e:
                failures += 1
                log(f"[{idx}/{len(changed)}] ERROR subiendo {rel}: {e!r}")

        for i, rel in enumerate(deleted, 1):
            remote_path = posixpath.join(REMOTE_ROOT, rel)
            try:
                client.retry(
                    lambda rp=remote_path: client.conn.delete(rp),
                    f"borrar {rel}",
                    attempts=2,
                )
                log(f"[borrado {i}/{len(deleted)}] {rel}")
            except Exception as e:
                if "550" in str(e):
                    log(f"  ya no existia: {rel}")
                else:
                    failures += 1
                    log(f"ERROR borrando {rel}: {e!r}")

        if failures:
            log(f"Deploy con {failures} error(es). No se actualiza el manifiesto.")
            return 1

        manifest_obj = {
            "version": 1,
            "files": {
                rel: {"sha256": local_hashes[rel], "size": local_sizes[rel]}
                for rel in sorted(local_files)
            },
        }
        payload = json.dumps(manifest_obj, ensure_ascii=False, indent=1).encode("utf-8")

        def save_manifest():
            client.conn.storbinary(
                f"STOR {MANIFEST_REMOTE}", io.BytesIO(payload)
            )

        client.retry(save_manifest, "guardar manifiesto", attempts=2)
        log("Manifiesto guardado. Deploy completado.")
        return 0
    finally:
        client.close()


if __name__ == "__main__":
    sys.exit(main())
