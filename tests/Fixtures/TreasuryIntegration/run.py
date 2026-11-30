"""Disposable HTTPS verification for LAUDAAPI, ByS and Treasury."""
from argparse import ArgumentParser
from contextlib import closing, contextmanager
import http.client
import json
import os
from pathlib import Path
import secrets
import shutil
import socket
import ssl
import subprocess
from tempfile import TemporaryDirectory
from threading import Thread
import time
from urllib.parse import parse_qs, urlsplit
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

HERE = Path(__file__).resolve().parent
PROJECTS = {"central": "laudaapi", "bys": "byslaudaapi", "treasury": "tesorerialaudaapi"}
BASE = HERE.parents[3]


def mysql_client(path, command="mysql"):
    return [command, "--no-defaults", "--protocol=SOCKET", f"--socket={path}", "-uroot", "--password="]


@contextmanager
def disposable_mysql(root):
    root.mkdir()
    (root/"tmp").mkdir()
    socket_path = root/"mysql.sock"
    common = [
        "mysqld", "--no-defaults", f"--datadir={root/'data'}", f"--tmpdir={root/'tmp'}",
        f"--secure-file-priv={root/'tmp'}", f"--socket={socket_path}", f"--pid-file={root/'mysql.pid'}",
        "--skip-networking", "--mysqlx=OFF", "--skip-log-bin", "--skip-name-resolve",
        "--innodb-use-native-aio=OFF", "--innodb-flush-method=fsync", "--innodb-buffer-pool-size=32M",
    ]
    with (root/"server.log").open("w+") as log:
        try:
            subprocess.run([*common, "--initialize-insecure"], stdout=log, stderr=log, check=True, timeout=90)
            server = subprocess.Popen(common, stdout=log, stderr=log)
            admin = mysql_client(socket_path, "mysqladmin")
            try:
                for _ in range(80):
                    if server.poll() is not None:
                        raise RuntimeError("MySQL terminó antes de abrir el socket.")
                    if socket_path.is_socket():
                        ready = subprocess.run([*admin, "ping"], capture_output=True, timeout=5)
                        if ready.returncode == 0:
                            break
                    time.sleep(0.25)
                else:
                    raise RuntimeError("MySQL no abrió el socket en el tiempo previsto.")
                yield socket_path
            finally:
                if server.poll() is None:
                    try:
                        shutdown = subprocess.run([*admin, "shutdown"], capture_output=True, timeout=10, check=False)
                        if shutdown.returncode and server.poll() is None:
                            server.terminate()
                    except (OSError, subprocess.TimeoutExpired):
                        server.terminate()
                    try:
                        server.wait(timeout=15)
                    except subprocess.TimeoutExpired:
                        server.kill()
                        server.wait(timeout=5)
        except Exception:
            log.flush()
            log.seek(0)
            for line in log.readlines()[-12:]:
                print(line.rstrip())
            raise

class Proxy(BaseHTTPRequestHandler):
    def log_message(self, *args):
        pass

    def forward(self):
        if self.command == "POST" and self.path.endswith("/acknowledgements") and self.server.drop_ack:
            self.server.drop_ack = False
            self.send_error(503)
            return
        body = self.rfile.read(int(self.headers.get("Content-Length", "0")))
        headers = {k: v for k, v in self.headers.items() if k.lower() not in ("connection", "content-length")}
        connection = http.client.HTTPConnection("127.0.0.1", self.server.target, timeout=24)
        with closing(connection):
            connection.request(self.command, self.path, body, headers)
            upstream = connection.getresponse()
            payload = upstream.read()
            self.send_response(upstream.status)
            for key, value in upstream.getheaders():
                if key.lower() not in ("transfer-encoding", "connection", "content-length"):
                    self.send_header(key, value)
            self.send_header("Content-Length", str(len(payload)))
            self.end_headers()
            self.wfile.write(payload)

    do_GET = do_POST = do_DELETE = forward


def port():
    with socket.socket() as local:
        local.bind(("127.0.0.1", 0))
        return local.getsockname()[1]


def main(root, mysql_socket=None):
    cert, key = root/"cert.pem", root/"key.pem"
    subprocess.run(["openssl", "req", "-x509", "-newkey", "rsa:2048", "-nodes", "-days", "1",
                    "-keyout", str(key), "-out", str(cert), "-subj", "/CN=127.0.0.1",
                    "-addext", "subjectAltName=IP:127.0.0.1"], check=True, capture_output=True)
    tls = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    tls.load_cert_chain(cert, key)
    client_tls = ssl.create_default_context(cafile=cert)
    servers = {app: ThreadingHTTPServer(("127.0.0.1", 0), Proxy) for app in PROJECTS}
    for server in servers.values():
        server.target = port()
        server.drop_ack = False
        server.socket = tls.wrap_socket(server.socket, server_side=True)
    urls = {app: f"https://127.0.0.1:{server.server_port}" for app, server in servers.items()}
    secrets_by_app = {app: secrets.token_hex(32) for app in ("bys", "treasury")}
    router = root/"router.php"
    router.write_text(r"""<?php
    require getcwd().'/vendor/autoload.php';
    $app = require getcwd().'/bootstrap/app.php';
    $_SERVER['HTTPS'] = 'on';
    if (getenv('PILOT_APP') === 'central') {
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        require getenv('PILOT_CENTRAL').'/tests/Support/BusinessIdentityApplication.php';
        \Tests\Support\BusinessIdentityApplication::registerSqliteFunctions();
    }
    $app->handleRequest(\Illuminate\Http\Request::capture());
    """)
    commands = ["php", "-d", f"curl.cainfo={cert}", "-d", f"openssl.cafile={cert}"]
    procs, envs, auth, schemas = {}, {}, {}, []
    mysql = mysql_client(mysql_socket) if mysql_socket else None

    def worker(app, *args, success=True):
        run = subprocess.run([*commands, str(HERE/"application.php"), *map(str, args)],
                             cwd=root/app, env=envs[app], text=True, capture_output=True, timeout=240)
        if success:
            assert run.returncode == 0 and "Exception" not in run.stdout, (
                app, args[0], run.stdout[:1000], run.stderr[-1500:])
        else:
            assert run.returncode != 0 or "Exception" in run.stdout, (app, args[0], run.stdout[:500])
        return run.stdout

    def req(app, method, path, payload=None, expected=200, headers=None):
        session = auth[app]
        with closing(http.client.HTTPSConnection("127.0.0.1", servers[app].server_port, context=client_tls, timeout=30)) as connection:
            connection.request(method, path, json.dumps(payload) if payload is not None else None,
                               {"Cookie": session["cookie"], "X-CSRF-TOKEN": session["csrf"],
                                "Accept": "application/json", "Content-Type": "application/json", **(headers or {})})
            response = connection.getresponse()
            body = response.read()
            assert response.status == expected, (app, method, path, response.status, expected, body[:750])
            return response.getheader("Location") if expected == 302 else json.loads(body) if body else None

    def link(service, receiver):
        company = auth[receiver]["company"]
        path = f"/business/identity/companies/1/{service}"
        started = req("central", "POST", path+"/requests", {"link_company": True})
        proof = req(receiver, "POST", "/business/identity/proofs", {"company_id": company, "request_token": started["request_token"]})
        activation = req("central", "POST", f"/business/identity/{service}/confirm", {"proof_token": proof["proof_token"]})
        ready = req(receiver, "POST", "/business/identity/activate", {"activation_token": activation["activation_token"]})
        req("central", "POST", f"/business/identity/{service}/ready", {"ready_token": ready["ready_token"]})
        location = req("central", "GET", f"/business/identity/companies/1/services/{service}/launch", expected=302)
        token = parse_qs(urlsplit(location).fragment)["token"][0]
        result = req(receiver, "POST", "/business/launch", {"token": token})
        assert result["destination"].endswith(f"={company}"), result

    if mysql_socket:
        socket_path = Path(mysql_socket).resolve()
        assert socket_path.is_relative_to("/tmp") and socket_path.is_socket(), "Usa el socket de una instancia descartable en /tmp."
        info = subprocess.check_output([*mysql, "-NBe", "SELECT VERSION(), @@skip_networking, @@datadir"], text=True, timeout=10)
        version, skip_networking, data_dir = info.strip().split("\t")
        assert version.startswith("8.") and skip_networking == "1" and Path(data_dir).resolve().is_relative_to("/tmp"), (
            "Se requiere MySQL 8 descartable con datos en /tmp y red desactivada."
        )
        print(f"MySQL {version} en entorno descartable.")

    try:
        for app, repo in PROJECTS.items():
            dst, src = root/app, BASE/repo
            dst.mkdir()
            for path in ("app", "config", "database", "resources", "routes", "vendor"):
                (dst/path).symlink_to(src/path, target_is_directory=True)
            for path in ("bootstrap/cache", "storage/framework/views", "storage/framework/cache/data", "storage/framework/sessions",
                         "storage/logs", "storage/app/private", "storage/app/public", "public"):
                (dst/path).mkdir(parents=True, exist_ok=True)
            for path in ("bootstrap/app.php", "bootstrap/providers.php", "composer.json"):
                shutil.copyfile(src/path, dst/path)
            db = dst/"database.sqlite"
            db.touch()
            env = {**os.environ, "NO_PROXY": "127.0.0.1", "no_proxy": "127.0.0.1", "APP_ENV": "local-integration", "APP_DEBUG": "false",
                   "APP_BASE_PATH": str(dst), "APP_URL": urls[app], "APP_KEY": "base64:YWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWE=",
                   "DB_CONNECTION": "sqlite", "DB_URL": "", "DB_DATABASE": str(db), "CACHE_STORE": "array", "SESSION_DRIVER": "file",
                   "SESSION_COOKIE": f"pilot_{app}", "SESSION_SECURE_COOKIE": "true", "QUEUE_CONNECTION": "sync", "MAIL_MAILER": "array",
                   "BCRYPT_ROUNDS": "4", "LOG_CHANNEL": "stderr", "PILOT_APP": app, "PILOT_CENTRAL": str(BASE/"laudaapi"),
                   "LAUDA_BUSINESS_IDENTITY_ENABLED": "true", "LAUDA_BUSINESS_ISSUER": urls["central"],
                   "LAUDA_BUSINESS_SECRET": secrets_by_app.get(app, ""), "LAUDA_BUSINESS_BYS_URL": urls["bys"],
                   "LAUDA_BUSINESS_BYS_SECRET": secrets_by_app["bys"], "LAUDA_BUSINESS_TESORERIA_URL": urls["treasury"],
                   "LAUDA_BUSINESS_TESORERIA_SECRET": secrets_by_app["treasury"], "LAUDA_BUSINESS_TESORERIA_PILOT_COMPANIES": "1",
                   "BYS_TREASURY_ORIGIN": urls["treasury"], "BYS_TREASURY_CONNECTIONS": "{}"}
            for group in ("config", "routes", "events", "packages", "services"):
                env[f"APP_{group.upper()}_CACHE"] = str(dst/"bootstrap/cache"/f"{group}.php")
            if mysql_socket and app != "central":
                schema = f"lauda_treasury_{app}_{secrets.token_hex(6)}"
                subprocess.run([*mysql, "-e", f"CREATE DATABASE {schema} CHARACTER SET utf8mb4"], check=True)
                schemas.append(schema)
                env.update(DB_CONNECTION="mysql", DB_SOCKET=str(mysql_socket), DB_DATABASE=schema, DB_USERNAME="root", DB_PASSWORD="")
            envs[app] = env
            args = [auth["bys"]["company"]] if app == "treasury" else []
            auth[app] = json.loads(worker(app, "seed", *args))
        envs["bys"]["BYS_TREASURY_CONNECTIONS"] = json.dumps({auth["bys"]["company"]: {
            "central_company_id": 1, "reference": auth["treasury"]["reference"], "token": auth["treasury"]["token"]}})
        for app in PROJECTS:
            with (root/app/"server.log").open("w") as log:
                procs[app] = subprocess.Popen([*commands, "-S", f"127.0.0.1:{servers[app].target}", str(router)],
                                              cwd=root/app, env=envs[app], stdout=log, stderr=log)
            Thread(target=servers[app].serve_forever, daemon=True).start()
        time.sleep(0.6)
        link("bys", "bys")
        payable = auth["bys"]["payable"]
        company = auth["bys"]["company"]
        path = f"/bys/accounts-payable/documents/{payable}"
        dest = {"destination": {"bank_reference": "BANCO-PILOTO", "holder": "Proveedor de prueba", "type": "checking", "number": "12345678901"}}
        req("bys", "POST", path+"/treasury", dest, expected=404, headers={"X-Bys-Company": str(auth["bys"]["other_company"])})
        req("bys", "POST", path+"/treasury", dest, expected=409)
        link("tesoreria", "treasury")
        assert "/cuentas-por-pagar" in req("bys", "GET", "/tesoreria", expected=302)
        receipt = req("bys", "POST", path+"/treasury")
        assert receipt["receipt_reference"] and req("bys", "POST", path+"/treasury") == receipt
        worker("bys", "assert", payable, "100.00", 0)
        manual = {"supplier_id": auth["bys"]["supplier"], "request_key": "manual-duplicate", "currency": "DOP",
                  "payment_method": "cash", "payment_date": time.strftime("%Y-%m-%d"), "local_source": "Caja",
                  "allocations": [{"accounts_payable_document_id": payable, "amount_original": "10.00"}]}
        req("bys", "POST", "/bys/accounts-payable/payments", manual, expected=409)
        worker("treasury", "approve")
        worker("bys", "pull", company)
        assert req("bys", "GET", path)["treasury"]["status"] == "planned"
        worker("treasury", "confirm", "40.00", 1)
        servers["treasury"].drop_ack = True
        worker("bys", "pull", company, success=False)
        worker("bys", "assert", payable, "60.00", 1)
        assert int(worker("bys", "pull", company)) > 0
        worker("bys", "assert", payable, "60.00", 1)
        worker("treasury", "confirm", "60.00", 2)
        worker("bys", "pull", company)
        worker("bys", "assert", payable, "0.00", 2)
        worker("treasury", "return", "10.00", 0)
        worker("bys", "pull", company)
        worker("bys", "assert", payable, "10.00", 3)
        worker("treasury", "return", "30.00", 1)
        worker("bys", "pull", company)
        worker("bys", "assert", payable, "40.00", 3)
        assert req("bys", "GET", path)["treasury"]["status"] == "returned"
        assert int(worker("bys", "pull", company)) == 0
        req("central", "DELETE", "/business/identity/companies/1/tesoreria", {"whole_company": True})
        req("central", "GET", "/business/identity/companies/1/services/tesoreria/launch", expected=409)
    except Exception:
        for app in procs:
            log = root/app/"server.log"
            errors = [line[:650] for line in log.read_text().splitlines() if ".ERROR:" in line]
            if errors:
                print(app, errors[-3:])
        raise
    finally:
        try:
            for proc in procs.values():
                proc.terminate()
            for proc in procs.values():
                try:
                    proc.wait(timeout=8)
                except subprocess.TimeoutExpired:
                    proc.kill()
                    proc.wait(timeout=5)
        finally:
            for schema in schemas:
                subprocess.run([*mysql, "-e", f"DROP DATABASE {schema}"], check=True, timeout=15)

if __name__ == "__main__":
    parser = ArgumentParser(description="Verifica el piloto HTTPS de Tesorería y ByS.")
    parser.add_argument("--mysql", action="store_true", help="Inicia una instancia descartable de MySQL 8 en /tmp.")
    args = parser.parse_args()
    if not __debug__:
        parser.error("Ejecuta la prueba con las aserciones de Python habilitadas.")
    existing_socket = os.getenv("LAUDA_TREASURY_MYSQL_SOCKET")
    if args.mysql and existing_socket:
        parser.error("Elige --mysql o LAUDA_TREASURY_MYSQL_SOCKET.")
    if args.mysql:
        missing = [name for name in ("mysqld", "mysql", "mysqladmin") if shutil.which(name) is None]
        if missing:
            parser.error(f"Faltan ejecutables de MySQL: {', '.join(missing)}.")
    native = args.mysql or existing_socket
    if native:
        try:
            with socket.socket(socket.AF_UNIX):
                pass
        except OSError as error:
            raise SystemExit(f"MySQL requiere un socket UNIX. Este entorno lo rechazó: {error}.") from None
    with TemporaryDirectory(prefix="treasury-pilot-", dir="/tmp") as directory:
        root = Path(directory)
        if args.mysql:
            with disposable_mysql(root/"mysql") as mysql_socket:
                main(root, mysql_socket)
        else:
            main(root, existing_socket)
    engine = "MySQL" if native else "SQLite"
    print(f"Piloto HTTPS aprobado en {engine}: Hub, dos empresas, envío, aprobación, parciales, acuse perdido, devoluciones y saldos.")
