"""Verify Hub → Assistant → POS using real Laravel endpoints and disposable data."""
from contextlib import closing
import hashlib
import hmac
import http.client
import json
import os
from pathlib import Path
import secrets
import shutil
import sqlite3
import ssl
import subprocess
import sys
from tempfile import TemporaryDirectory
from threading import Thread
import time
from urllib.parse import parse_qs, urlsplit
from http.server import ThreadingHTTPServer

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent/"TreasuryIntegration"))
from run import Proxy, port

BASE = HERE.parents[3]
PROJECTS = {"central": "laudaapi", "pos": "poslaudaapi", "asistente": "asistentelaudaapi"}


def run(root):
    cert, key = root/"crt.pem", root/"key.pem"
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
    keys = {app: secrets.token_hex(32) for app in PROJECTS}
    meta_key = secrets.token_hex(32)
    php = ["php", "-d", f"curl.cainfo={cert}", "-d", f"openssl.cafile={cert}"]
    router = root/"router.php"
    router.write_text(r"""<?php
    require getcwd().'/vendor/autoload.php';
    $app = require getcwd().'/bootstrap/app.php';
    $_SERVER['HTTPS'] = 'on';
    $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if (getenv('PILOT_APP') === 'central') {
        require getenv('PILOT_CENTRAL').'/tests/Support/BusinessIdentityApplication.php';
        Tests\Support\BusinessIdentityApplication::registerSqliteFunctions();
    }
    if (getenv('PILOT_APP') === 'asistente') {
        \Illuminate\Support\Facades\Http::fake([
            'https://meta.pilot.invalid/*' => fn () => \Illuminate\Support\Facades\Http::response([
                'messages' => [['id' => 'mock-outbound-'.(string) \Illuminate\Support\Str::uuid()]],
            ]),
        ])->preventStrayRequests()->allowStrayRequests(['https://127.0.0.1:*']);
    }
    $app->handleRequest(\Illuminate\Http\Request::capture());
    """)
    procs, auth = {}, {}

    def req(app, method, path, payload=None, expected=200, webhook=False):
        session = auth[app]
        body = json.dumps(payload).encode() if payload is not None else b""
        headers = {"Cookie": session["cookie"], "X-CSRF-TOKEN": session["csrf"],
                   "Content-Type": "application/json", "Accept": "application/json"}
        if webhook:
            headers["X-Hub-Signature-256"] = "sha256=" + hmac.new(meta_key.encode(), body, hashlib.sha256).hexdigest()
        with closing(http.client.HTTPSConnection("127.0.0.1", servers[app].server_port, context=client_tls, timeout=30)) as connection:
            connection.request(method, path, body, headers)
            response = connection.getresponse()
            data = response.read()
            assert response.status == expected, (app, path, response.status, expected, data[:600])
            return response.getheader("Location") if expected == 302 else json.loads(data) if data else None

    def link(service):
        start = req("central", "POST", f"/business/identity/companies/1/{service}/requests", {"link_company": True})
        proof = req(service, "POST", "/business/identity/proofs", {"company_id": 1, "request_token": start["request_token"]})
        activation = req("central", "POST", f"/business/identity/{service}/confirm", {"proof_token": proof["proof_token"]})
        ready = req(service, "POST", "/business/identity/activate", {"activation_token": activation["activation_token"]})
        req("central", "POST", f"/business/identity/{service}/ready", {"ready_token": ready["ready_token"]})

    def message(suffix, participant, text, account="100000001", expected=200):
        return req("asistente", "POST", "/api/webhooks/whatsapp", {"object": "whatsapp_business_account",
                   "entry": [{"changes": [{"field": "messages", "value": {"metadata": {"phone_number_id": account},
                   "messages": [{"id": f"pilot-{suffix}", "from": participant, "type": "text", "text": {"body": text}}]}}]}]},
                   webhook=True, expected=expected)

    def state(query, expected):
        for _ in range(40):
            with sqlite3.connect(root/"asistente/database.sqlite") as db:
                value = db.execute(query).fetchall()
            if value == expected:
                return
            time.sleep(.15)
        raise AssertionError((query, value, expected))

    try:
        for app, name in PROJECTS.items():
            src, dst = BASE/name, root/app
            dst.mkdir()
            for path in ("app", "config", "database", "resources", "routes", "vendor"):
                (dst/path).symlink_to(src/path, target_is_directory=True)
            if app == "asistente":
                (dst/"database").unlink()
                (dst/"database").mkdir()
                for path in ("factories", "seeders"):
                    (dst/"database"/path).symlink_to(src/"database"/path, target_is_directory=True)
                shutil.copytree(src/"database/migrations", dst/"database/migrations")
                # Translate index introspection in the disposable SQLite copies.
                for name in ("2026_09_04_234500_install_departmental_mvp_contract.php",
                             "2026_09_17_210000_enable_multiple_whatsapp_numbers.php"):
                    migration = dst/"database/migrations"/name
                    text = migration.read_text().replace(
                        "collect(DB::select('SHOW INDEX FROM `channel_accounts`'))",
                        "collect(Schema::getIndexes('channel_accounts'))->map(fn ($index) => (object) ['Key_name' => $index['name']])",
                    )
                    migration.write_text(text)
            for path in ("bootstrap/cache", "storage/framework/views", "storage/framework/cache/data", "storage/framework/sessions",
                         "storage/logs", "storage/app/private", "storage/app/public", "public"):
                (dst/path).mkdir(parents=True)
            for path in ("bootstrap/app.php", "bootstrap/providers.php", "composer.json"):
                shutil.copyfile(src/path, dst/path)
            db = dst/"database.sqlite"
            db.touch()
            env = {**os.environ, "NO_PROXY": "127.0.0.1", "no_proxy": "127.0.0.1",
                   "APP_ENV": "local-integration", "APP_DEBUG": "false", "APP_BASE_PATH": str(dst), "APP_URL": urls[app],
                   "APP_KEY": "base64:YWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWE=", "DB_CONNECTION": "sqlite",
                   "DB_URL": "", "DB_DATABASE": str(db), "CACHE_STORE": "array", "SESSION_DRIVER": "file",
                   "SESSION_COOKIE": f"pilot_{app}", "SESSION_SECURE_COOKIE": "true", "QUEUE_CONNECTION": "sync", "MAIL_MAILER": "array",
                   "BCRYPT_ROUNDS": "4", "LOG_CHANNEL": "stderr", "PILOT_APP": app, "PILOT_CENTRAL": str(BASE/"laudaapi"),
                   "LAUDA_BUSINESS_IDENTITY_ENABLED": "true", "LAUDA_BUSINESS_ISSUER": urls["central"],
                   "LAUDA_BUSINESS_POS_URL": urls["pos"], "LAUDA_BUSINESS_POS_SECRET": keys["pos"],
                   "LAUDA_BUSINESS_ASISTENTE_URL": urls["asistente"], "LAUDA_BUSINESS_SECRET": keys[app],
                   "LAUDA_BUSINESS_ASISTENTE_SECRET": keys["asistente"], "LAUDA_BUSINESS_ASISTENTE_PILOT_COMPANIES": "1",
                   "WHATSAPP_CLOUD_API_BASE_URL": "https://meta.pilot.invalid", "WHATSAPP_CLOUD_API_VERSION": "v99.0",
                   "WHATSAPP_CLOUD_API_APP_SECRET": meta_key, "WHATSAPP_CLOUD_API_ACCESS_TOKEN": "synthetic",
                   "WHATSAPP_CLOUD_API_PHONE_NUMBER_ID": "100000001", "WHATSAPP_CLOUD_API_BUSINESS_ACCOUNT_ID": "100000002"}
            for group in ("config", "routes", "events", "packages", "services"):
                env[f"APP_{group.upper()}_CACHE"] = str(dst/"bootstrap/cache"/f"{group}.php")
            result = subprocess.run([*php, str(HERE/"assistant_pilot.php")], cwd=dst, env=env, capture_output=True, text=True, timeout=160)
            assert result.returncode == 0, (app, result.stdout[:1600], result.stderr[-800:])
            try:
                auth[app] = json.loads(result.stdout)
            except json.JSONDecodeError:
                raise AssertionError((app, result.stdout[:2200], result.stderr[-1000:])) from None
            with (dst/"server.log").open("w") as log:
                procs[app] = subprocess.Popen([*php, "-S", f"127.0.0.1:{servers[app].target}", str(router)], cwd=dst, env=env, stdout=log, stderr=log)
            Thread(target=servers[app].serve_forever, daemon=True).start()
        time.sleep(.5)
        link("pos")
        link("asistente")
        location = req("central", "GET", "/business/identity/companies/1/services/asistente/launch", expected=302)
        token = parse_qs(urlsplit(location).fragment)["token"][0]
        assert req("asistente", "POST", "/business/launch", {"token": token})["destination"] == "/dashboard"
        message("stock", "15550000001", "stock PILOTO-01")
        state("SELECT count(*) FROM conversation_messages WHERE direction='outbound' AND body_text LIKE 'Hay disponibilidad%'", [(1,)])
        message("stock", "15550000001", "stock PILOTO-01")
        state("SELECT count(*) FROM conversation_messages WHERE external_message_id='pilot-stock'", [(1,)])
        state("SELECT count(*) FROM conversation_messages WHERE direction='outbound' AND body_text LIKE 'Hay disponibilidad%'", [(1,)])
        message("foreign-number", "15550000002", "stock PILOTO-01", account="100000099", expected=422)
        message("operator", "15550000001", "asesor")
        state("SELECT count(*) FROM conversation_handoffs", [(1,)])
        with sqlite3.connect(root/"asistente/database.sqlite") as db:
            (conversation,) = db.execute("SELECT conversation_id FROM conversation_handoffs").fetchone()
        req("asistente", "POST", f"/conversations/{conversation}/handoff/take", expected=302)
        state("SELECT status, assigned_user_id FROM conversation_handoffs", [("assigned", 1)])
        with sqlite3.connect(root/"asistente/database.sqlite") as db:
            db.execute("UPDATE integration_entity_links SET external_entity_id='2' WHERE local_entity_type='branch'")
        message("foreign-branch", "15550000003", "stock PILOTO-01")
        state("SELECT count(*) FROM conversation_handoffs", [(2,)])
        state("SELECT count(*) FROM conversation_messages WHERE direction='outbound' AND body_text LIKE 'Hay disponibilidad%'", [(1,)])
        with sqlite3.connect(root/"asistente/database.sqlite") as db:
            db.execute("UPDATE integration_entity_links SET external_entity_id='1' WHERE local_entity_type='branch'")
        with sqlite3.connect(root/"central/database.sqlite") as db:
            db.execute("UPDATE subscription_items SET status='cancelled' WHERE service_id=(SELECT id FROM services WHERE service_key='pos')")
        message("pos-no-access", "15550000005", "stock PILOTO-01")
        state("SELECT count(*) FROM conversation_handoffs", [(3,)])
        req("central", "DELETE", "/business/identity/companies/1/asistente", {"whole_company": True})
        req("asistente", "GET", "/dashboard", expected=403)
        message("revoked", "15550000004", "stock PILOTO-01")
        state("SELECT count(*) FROM conversation_messages WHERE direction='outbound' AND body_text LIKE 'Hay disponibilidad%'", [(1,)])
        with sqlite3.connect(root/"pos/database.sqlite") as db:
            assert db.execute("SELECT count(*) FROM business_identity_nonces WHERE purpose='assist-stock-read'").fetchone() == (1,)
        print("Asistente ↔ POS: apertura desde Hub, disponibilidad, duplicado, número ajeno, sucursal cruzada, operador y revocación aprobados.")
    except Exception:
        for app in procs:
            errors = [line[:650] for line in (root/app/"server.log").read_text().splitlines() if ".ERROR:" in line]
            if errors:
                print(app, errors[-3:])
        raise
    finally:
        for proc in procs.values():
            proc.terminate()
        for proc in procs.values():
            proc.wait(timeout=8)


if __name__ == "__main__":
    with TemporaryDirectory(prefix="assistant-pilot-", dir="/tmp") as directory:
        run(Path(directory))
