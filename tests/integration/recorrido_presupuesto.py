"""Informe y aprobación HTTP en una base temporal; nunca utiliza Neon ni la base local."""

import argparse
from concurrent.futures import ThreadPoolExecutor
import datetime
import hashlib
import html
import http.cookiejar
import json
import os
from pathlib import Path
import re
import secrets
import shutil
import socket
import sqlite3
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--pg-bin', type=Path)
    parser.add_argument('--artifacts-dir', type=Path)
    args = parser.parse_args()
    root = Path(__file__).resolve().parents[2]
    php = shutil.which('php')
    original = root / 'writable/sipac.db'
    huella = hashlib.sha256(original.read_bytes()).hexdigest() if original.exists() else None
    servidores = []
    pg_iniciado = False

    def comando(*cmd, **kwargs):
        r = subprocess.run(cmd, capture_output=True, text=True, **kwargs)
        assert r.returncode == 0, r.stdout + r.stderr
        return r.stdout.strip()

    with tempfile.TemporaryDirectory(prefix='sipac-informe-', dir='/private/tmp') as temporal:
        carpeta = Path(temporal)
        pg = args.pg_bin.resolve() if args.pg_bin else None
        registro = (carpeta / 'servidor.log').open('w')
        entorno = dict(os.environ)
        clave = 'Informe-Prueba-2026!' + secrets.token_hex(8)
        entorno.update({'CI_ENVIRONMENT': 'production', 'SIPAC_DEPLOYMENT': '', 'VERCEL': '',
                        'SIPAC_DATABASE_URL': '', 'DATABASE_URL': '', 'DATABASE_URL_UNPOOLED': '',
                        'SIPAC_WRITABLE_PATH': str(carpeta / 'writable'),
                        'SIPAC_ADMIN_CORREO': 'admin@informe.example', 'SIPAC_ADMIN_CLAVE': clave,
                        'app.indexPage': '', 'app.registroHabilitado': 'false',
                        'app.forceGlobalSecureRequests': 'false', 'cookie.secure': 'false',
                        'database.default.DBDriver': 'SQLite3', 'database.default.database': str(carpeta / 'test.db')})
        for nombre in ['cache', 'logs', 'session', 'uploads', 'debugbar']:
            (carpeta / 'writable' / nombre).mkdir(parents=True, exist_ok=True)
        sqlite_path = carpeta / 'writable/sipac.db'
        try:
            if pg:
                comando(str(pg / 'initdb'), '-D', str(carpeta / 'pg'), '-U', 'sipac', '--auth=trust', '--no-locale', '--encoding=UTF8')
                comando(str(pg / 'pg_ctl'), '-D', str(carpeta / 'pg'), '-l', str(carpeta / 'pg.log'), '-o',
                        f"-k {carpeta} -c listen_addresses='' -p 55437", '-w', 'start')
                pg_iniciado = True
                entorno.pop('database.default.DBDriver')
                entorno.pop('database.default.database')
                entorno['SIPAC_DATABASE_URL'] = 'postgresql://sipac@localhost:55437/postgres?' + urllib.parse.urlencode({'host': str(carpeta), 'sslmode': 'disable'})

            def sql(query):
                if pg:
                    return comando(str(pg / 'psql'), '-h', str(carpeta), '-p', '55437', '-U', 'sipac', '-d', 'postgres',
                                   '-v', 'ON_ERROR_STOP=1', '-Atc', query)
                with sqlite3.connect(sqlite_path) as db:
                    filas = db.execute(query).fetchall()
                    return '\n'.join('|'.join('' if valor is None else str(valor) for valor in fila) for fila in filas)

            def servidor():
                with socket.socket() as libre:
                    libre.bind(('127.0.0.1', 0))
                    puerto = libre.getsockname()[1]
                origen = f'http://127.0.0.1:{puerto}'
                env = dict(entorno, SIPAC_BASE_URL=origen + '/')
                proceso = subprocess.Popen([php, '-d', 'variables_order=EGPCS', '-S', f'127.0.0.1:{puerto}', '-t', 'public',
                                            'vendor/codeigniter4/framework/system/rewrite.php'], cwd=root, env=env,
                                           stdout=registro, stderr=registro)
                servidores.append(proceso)
                for _ in range(80):
                    try:
                        with socket.create_connection(('127.0.0.1', puerto), timeout=.2):
                            return origen
                    except OSError:
                        time.sleep(.05)
                raise AssertionError('No arrancó PHP')

            entorno['SIPAC_BASE_URL'] = 'http://127.0.0.1:8080/'
            comando(php, '-d', 'variables_order=EGPCS', 'spark', 'migrate', '--all', cwd=root, env=entorno)
            if not pg:
                bases = list(carpeta.rglob('*.db'))
                assert len(bases) == 1, bases
                sqlite_path = bases[0]
            comando(php, '-d', 'variables_order=EGPCS', 'spark', 'db:seed', 'DatabaseSeeder', cwd=root, env=entorno)

            class Cliente:
                def __init__(self, origen):
                    self.origen = origen
                    class Local(urllib.request.HTTPRedirectHandler):
                        def redirect_request(self, req, fp, code, msg, headers, newurl):
                            assert newurl.startswith(origen + '/'), 'Redirección fuera del servidor de prueba'
                            return super().redirect_request(req, fp, code, msg, headers, newurl)
                    self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), Local())

                def pedir(self, ruta, campos=None, estado=200):
                    data = urllib.parse.urlencode(campos, doseq=True).encode() if campos is not None else None
                    try:
                        r = self.opener.open(self.origen + ruta, data=data, timeout=20)
                    except urllib.error.HTTPError as e:
                        r = e
                    cuerpo = r.read().decode()
                    assert r.status == estado, f'{ruta}: HTTP {r.status}, esperaba {estado}: {cuerpo[:1200]}'
                    return cuerpo, r.geturl()

                def enviar(self, formulario, destino, campos, estado=200):
                    cuerpo, _ = self.pedir(formulario)
                    token = re.search(r'name="sipac_csrf"[^>]*value="([^"]+)"', cuerpo)
                    assert token, 'Falta CSRF: ' + formulario
                    return self.pedir(destino, [('sipac_csrf', html.unescape(token[1]))] + list(campos), estado)

                def login(self):
                    _, url = self.enviar('/', '/login', [('correo', entorno['SIPAC_ADMIN_CORREO']), ('password', clave)])
                    assert url.endswith('/panel'), 'No inició sesión'

            cliente = Cliente(servidor())
            cliente.login()
            ofertas, _ = cliente.pedir('/api/productos/2/cotizaciones')
            oferta = str(json.loads(ofertas)['data'][0]['id'])
            hoy = datetime.datetime.now(datetime.timezone(datetime.timedelta(hours=-5))).date().isoformat()

            def plan(presupuesto=1):
                cuerpo, url = cliente.enviar('/planificacion/nueva', '/planificacion/guardar', [
                    ('presupuesto_id', str(presupuesto)), ('fecha_corte', hoy), ('producto_id[]', '2'),
                    ('historial[]', '10,12,14'), ('detalle_cotizacion_id[]', oferta)])
                coincide = re.search(r'/planificacion/(\d+)$', url)
                assert coincide, 'No se creó el plan'
                return int(coincide[1]), cuerpo

            sql('UPDATE presupuestos SET monto_autorizado=100 WHERE id=1')
            primero, proyeccion = plan()
            assert 'No hay periodos históricos comparables' in proyeccion
            assert 'Proyección antes de aprobar' in proyeccion
            assert sql('SELECT COUNT(*) FROM analisis_presupuestarios') == '0'
            antes = {tabla: sql(f'SELECT COUNT(*) FROM {tabla}') for tabla in ['usuarios', 'productos', 'presupuestos', 'ordenes_compra', 'movimientos_inventario']}
            entorno['SIPAC_HISTORIAL_PERIODO'] = sql('SELECT periodo FROM presupuestos WHERE id=1')
            for _ in range(2):
                if pg:
                    privado = carpeta / 'conexion.env'
                    privado.write_text('SIPAC_DATABASE_URL=' + entorno['SIPAC_DATABASE_URL']
                                       + '\nSIPAC_BASE_URL=https://sipac.example/\nSIPAC_HISTORIAL_PERIODO='
                                       + entorno['SIPAC_HISTORIAL_PERIODO'] + '\n')
                    privado.chmod(0o600)
                    comando(php, 'despliegue/actualizar-neon.php', str(privado), cwd=root, env=entorno)
                else:
                    comando(php, '-d', 'variables_order=EGPCS', 'spark', 'db:seed', 'HistorialPresupuestarioSeeder', cwd=root, env=entorno)
            assert sql('SELECT COUNT(*) FROM referencias_presupuestarias') == '12'
            assert antes == {tabla: sql(f'SELECT COUNT(*) FROM {tabla}') for tabla in antes}
            sql('UPDATE referencias_presupuestarias SET monto=15')
            proyeccion, _ = cliente.pedir(f'/planificacion/{primero}')
            assert 'datos simulados' in proyeccion and 'Revisar próximas compras' in proyeccion
            aprobado, _ = cliente.enviar(f'/planificacion/{primero}', f'/planificacion/{primero}/aprobar', [])
            assert 'Resultado guardado al aprobar' in aprobado
            guardado = sql(f'SELECT resultado_json FROM analisis_presupuestarios WHERE plan_id={primero}')
            evidencia = json.loads(guardado)
            assert evidencia['tipo'] == 'APROBACION' and evidencia['origen_historial'] == 'SIMULADO'
            assert evidencia['puede_aprobar'] and evidencia['estado'] == 'REVISAR'
            assert abs(evidencia['importe_plan'] - 60.90) < .001
            assert abs(evidencia['saldo'] - 39.10) < .001
            assert sql(f"SELECT estado FROM planes_compra WHERE id={primero}") == 'APROBADO'
            cliente.enviar(f'/planificacion/{primero}', f'/planificacion/{primero}/aprobar', [])
            assert sql('SELECT COUNT(*) FROM ordenes_compra') == '1'
            assert sql('SELECT COUNT(*) FROM analisis_presupuestarios') == '1'

            sql('UPDATE presupuestos SET monto_autorizado=2000 WHERE id=1')
            sql('UPDATE referencias_presupuestarias SET monto=999')
            segundo, _ = plan()
            cliente.enviar(f'/planificacion/{segundo}', f'/planificacion/{segundo}/aprobar', [])
            assert sql(f'SELECT resultado_json FROM analisis_presupuestarios WHERE plan_id={primero}') == guardado
            inmutable, _ = cliente.pedir(f'/planificacion/{primero}')
            assert '$39.10' in inmutable and 'Resultado guardado al aprobar' in inmutable
            sql('UPDATE presupuestos SET monto_autorizado=131.80 WHERE id=1')
            tercero, excedido = plan()
            assert 'La compra supera el presupuesto' in excedido
            cliente.enviar(f'/planificacion/{tercero}', f'/planificacion/{tercero}/aprobar', [])
            assert sql(f'SELECT estado FROM planes_compra WHERE id={tercero}') == 'BORRADOR'
            assert sql(f'SELECT COUNT(*) FROM analisis_presupuestarios WHERE plan_id={tercero}') == '0'
            assert sql('SELECT COUNT(*) FROM ordenes_compra') == '2'
            sql(f"UPDATE ordenes_compra SET estado='CANCELADA' WHERE plan_id={segundo}")
            cliente.enviar(f'/planificacion/{tercero}', f'/planificacion/{tercero}/aprobar', [])
            nuevo = json.loads(sql(f'SELECT resultado_json FROM analisis_presupuestarios WHERE plan_id={tercero}'))
            assert abs(nuevo['comprometido_anterior'] - 60.90) < .001
            assert abs(nuevo['saldo'] - 10) < .001

            # Un fallo al guardar la evidencia revierte también órdenes y estado.
            sql('UPDATE presupuestos SET monto_autorizado=2000 WHERE id=1')
            cuarto, _ = plan()
            antes_ordenes = sql('SELECT COUNT(*) FROM ordenes_compra')
            if pg:
                sql("CREATE FUNCTION falla_informe() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'fallo de prueba'; END; $$")
                sql('CREATE TRIGGER falla_informe BEFORE INSERT ON analisis_presupuestarios FOR EACH ROW EXECUTE FUNCTION falla_informe()')
            else:
                sql("CREATE TRIGGER falla_informe BEFORE INSERT ON analisis_presupuestarios BEGIN SELECT RAISE(ABORT, 'fallo de prueba'); END")
            cliente.enviar(f'/planificacion/{cuarto}', f'/planificacion/{cuarto}/aprobar', [], estado=500)
            assert sql(f'SELECT estado FROM planes_compra WHERE id={cuarto}') == 'BORRADOR'
            assert sql('SELECT COUNT(*) FROM ordenes_compra') == antes_ordenes
            assert sql(f'SELECT COUNT(*) FROM analisis_presupuestarios WHERE plan_id={cuarto}') == '0'
            sql('DROP TRIGGER falla_informe ON analisis_presupuestarios' if pg else 'DROP TRIGGER falla_informe')

            if pg:
                # Dos procesos y sesiones distintas compiten por el mismo saldo.
                sql("INSERT INTO presupuestos (periodo,monto_autorizado) VALUES ('2099-01',100)")
                presupuesto = int(sql("SELECT id FROM presupuestos WHERE periodo='2099-01'"))
                a, _ = plan(presupuesto)
                b, _ = plan(presupuesto)
                cliente2 = Cliente(servidor())
                cliente2.login()
                with ThreadPoolExecutor(max_workers=2) as ejecutor:
                    futuros = [ejecutor.submit(c.enviar, f'/planificacion/{pid}', f'/planificacion/{pid}/aprobar', [])
                               for c, pid in [(cliente, a), (cliente2, b)]]
                    for futuro in futuros:
                        futuro.result()
                assert sql(f"SELECT COUNT(*) FROM planes_compra WHERE id IN ({a},{b}) AND estado='APROBADO'") == '1'
                assert float(sql(f'SELECT SUM(total) FROM ordenes_compra WHERE presupuesto_id={presupuesto}')) <= 100
                assert sql(f'SELECT COUNT(*) FROM analisis_presupuestarios WHERE plan_id IN ({a},{b})') == '1'

            if args.artifacts_dir:
                args.artifacts_dir.mkdir(parents=True, exist_ok=True)
                shutil.copyfile(root / 'public/css/sipac.css', args.artifacts_dir / 'sipac.css')
                for nombre, pagina in [('proyeccion', proyeccion), ('aprobado', aprobado), ('excedido', excedido)]:
                    pagina = re.sub(r'(<link\b[^>]*rel="stylesheet"[^>]*href=")[^"]+(")', r'\g<1>sipac.css\2', pagina)
                    assert 'href="sipac.css"' in pagina, 'La captura debe utilizar el CSS local'
                    (args.artifacts_dir / (nombre + '.html')).write_text(pagina)
            assert huella == (hashlib.sha256(original.read_bytes()).hexdigest() if original.exists() else None)
            print('OK: informe HTTP, seed idempotente, alerta histórica, aprobación, evidencia inmutable, saldo, cancelaciones y rollback' + ('; concurrencia PostgreSQL.' if pg else ' en SQLite.'))
        finally:
            for proceso in servidores:
                proceso.terminate()
                proceso.wait(timeout=5)
            registro.close()
            if pg_iniciado:
                subprocess.run([str(pg / 'pg_ctl'), '-D', str(carpeta / 'pg'), '-m', 'fast', '-w', 'stop'], capture_output=True)


if __name__ == '__main__':
    main()
