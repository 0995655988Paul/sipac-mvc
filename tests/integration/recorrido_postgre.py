"""Recorrido con PostgreSQL temporal: no utiliza bases ni cuentas del propietario."""

import argparse
import datetime
import http.cookiejar
import json
import os
from pathlib import Path
import re
import secrets
import shutil
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--pg-bin', required=True, type=Path)
    args = parser.parse_args()
    proyecto = Path(__file__).resolve().parents[2]
    php = shutil.which('php')
    assert php, 'PHP debe estar instalado'
    pg_bin = args.pg_bin.resolve()
    servidor = None
    pg_iniciado = False

    def comando(*argumentos, **opciones):
        resultado = subprocess.run(argumentos, capture_output=True, text=True, **opciones)
        assert resultado.returncode == 0, resultado.stdout + resultado.stderr
        return resultado.stdout

    with tempfile.TemporaryDirectory(prefix='sipac-pg-', dir='/private/tmp') as temporal:
        carpeta = Path(temporal)
        datos = carpeta / 'datos'
        try:
            comando(str(pg_bin / 'initdb'), '-D', str(datos), '-U', 'sipac', '--auth=trust', '--no-locale', '--encoding=UTF8')
            # Solo socket privado de esta prueba: no abre PostgreSQL a la red.
            comando(str(pg_bin / 'pg_ctl'), '-D', str(datos), '-l', str(carpeta / 'postgres.log'), '-o',
                    f"-k {carpeta} -c listen_addresses='' -p 55439", '-w', 'start')
            pg_iniciado = True

            def sql(consulta):
                return comando(str(pg_bin / 'psql'), '-h', str(carpeta), '-p', '55439', '-U', 'sipac', '-d', 'postgres',
                               '-v', 'ON_ERROR_STOP=1', '-Atc', consulta).strip()

            # Verifica también los espacios y caracteres especiales en una URL.
            sql('CREATE ROLE "sipac prueba" LOGIN SUPERUSER')
            usuario_url = urllib.parse.quote('sipac prueba', safe='')
            clave_url = urllib.parse.quote("prueba://con\\barra'y espacios", safe='')

            with socket.socket() as libre:
                libre.bind(('127.0.0.1', 0))
                puerto = libre.getsockname()[1]
            origen = f'http://127.0.0.1:{puerto}'
            entorno = dict(os.environ)
            for nombre in ['SIPAC_DEPLOYMENT', 'VERCEL']:
                entorno.pop(nombre, None)
            clave = secrets.token_urlsafe(24)
            entorno.update({
                'CI_ENVIRONMENT': 'production',
                'SIPAC_DATABASE_URL': f'postgresql://{usuario_url}:{clave_url}@localhost:55439/postgres?' + urllib.parse.urlencode({'host': str(carpeta), 'sslmode': 'disable'}),
                'SIPAC_BASE_URL': origen + '/',
                'SIPAC_WRITABLE_PATH': str(carpeta / 'writable'),
                'SIPAC_ADMIN_CORREO': 'admin@prueba.example', 'SIPAC_ADMIN_CLAVE': clave,
                'app.indexPage': '', 'app.registroHabilitado': 'false', 'app.forceGlobalSecureRequests': 'false',
                # HTTP se usa únicamente para esta prueba local, sin datos reales.
                'cookie.secure': 'false',
            })

            def carpetas():
                for nombre in ['cache', 'logs', 'session', 'uploads', 'debugbar']:
                    (Path(entorno['SIPAC_WRITABLE_PATH']) / nombre).mkdir(parents=True, exist_ok=True)

            carpetas()
            # Precarga el entorno de prueba para que .env local no lo sustituya.
            comando(php, '-d', 'variables_order=EGPCS', 'spark', 'migrate', '--all', cwd=proyecto, env=entorno)
            comando(php, '-d', 'variables_order=EGPCS', 'spark', 'db:seed', 'DatabaseSeeder', cwd=proyecto, env=entorno)
            assert sql('SELECT COUNT(*) FROM productos WHERE activo') == '8'
            assert sql('SELECT COUNT(*) FROM proveedores WHERE activo') == '3'
            assert sql('SELECT COUNT(*) FROM detalle_cotizaciones') == '24'
            assert sql('SELECT correo FROM usuarios') == 'admin@prueba.example', sql('SELECT correo FROM usuarios')
            assert sql('SELECT activo FROM usuarios') == 't'
            verificacion = dict(entorno, SIPAC_TEST_HASH=sql('SELECT clave_hash FROM usuarios'))
            comando(php, '-r', "exit(password_verify(getenv('SIPAC_ADMIN_CLAVE'),getenv('SIPAC_TEST_HASH'))?0:1);", env=verificacion)

            cookies = http.cookiejar.CookieJar()
            cliente = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cookies))
            registro = (carpeta / 'php.log').open('w')

            def arrancar():
                proceso = subprocess.Popen([php, '-d', 'variables_order=EGPCS', '-S', f'127.0.0.1:{puerto}', '-t', 'public',
                                            'vendor/codeigniter4/framework/system/rewrite.php'],
                                           cwd=proyecto, env=entorno, stdout=registro, stderr=registro)
                for intento in range(60):
                    try:
                        with socket.create_connection(('127.0.0.1', puerto), timeout=0.2):
                            return proceso
                    except OSError:
                        time.sleep(0.05)
                proceso.terminate()
                raise AssertionError('No arrancó el servidor PHP de prueba')

            def pedir(ruta, campos=None, estado=200):
                cuerpo = urllib.parse.urlencode(campos, doseq=True).encode() if campos is not None else None
                try:
                    respuesta = cliente.open(origen + ruta, data=cuerpo, timeout=15)
                except urllib.error.HTTPError as error:
                    respuesta = error
                texto = respuesta.read().decode()
                assert respuesta.status == estado, f'{ruta}: HTTP {respuesta.status}\n{texto[:500]}'
                return texto, respuesta.geturl()

            def enviar(formulario, destino, campos, estado=200):
                texto, _ = pedir(formulario)
                token = re.search(r'name="sipac_csrf"[^>]*value="([^"]+)"', texto)
                assert token, formulario + ': falta el token CSRF'
                return pedir(destino, [('sipac_csrf', token[1])] + list(campos), estado)

            servidor = arrancar()
            texto, _ = pedir('/')
            assert 'Registrar cuenta' not in texto
            pedir('/registro', estado=404)
            enviar('/', '/registro', [], estado=404)
            texto, url = enviar('/', '/login', [('correo', 'admin@prueba.example'), ('password', clave)])
            assert url.endswith('/panel'), 'Acceso: ' + url + '\n' + re.sub('<[^>]+>', ' ', texto)[-1800:]

            def paneles():
                for ruta in ['/panel', '/productos', '/inventario', '/proveedores', '/cotizaciones', '/presupuestos', '/planificacion']:
                    texto, url = pedir(ruta)
                    assert url.endswith(ruta), ruta + ': se perdió la sesión'
                    assert 'Administrador: Administrador SIPAC' in texto

            paneles()
            assert int(sql('SELECT COUNT(*) FROM sipac_sesiones')) > 0

            # Cambia de proceso y de carpeta temporal: la sesión depende de PostgreSQL.
            servidor.terminate()
            servidor.wait(timeout=5)
            entorno['SIPAC_WRITABLE_PATH'] = str(carpeta / 'otro-writable')
            carpetas()
            servidor = arrancar()
            paneles()

            enviar('/inventario', '/inventario/movimientos/guardar', [
                ('producto_id', '1'), ('tipo', 'consumo'), ('cantidad', '2'), ('motivo', 'Prueba aislada'),
            ])
            assert sql("SELECT SUM(CASE WHEN tipo='consumo' THEN -cantidad ELSE cantidad END) FROM movimientos_inventario WHERE producto_id=1") == '13'

            ofertas, _ = pedir('/api/productos/2/cotizaciones')
            oferta = int(json.loads(ofertas)['data'][0]['id'])
            proveedor = int(sql(f'SELECT c.proveedor_id FROM detalle_cotizaciones dc JOIN cotizaciones c ON c.id=dc.cotizacion_id WHERE dc.id={oferta}'))
            _, url = enviar('/planificacion/nueva', '/planificacion/guardar', [
                ('presupuesto_id', '1'), ('fecha_corte', datetime.date.today().isoformat()),
                ('producto_id[]', '2'), ('historial[]', '10,12,14'), ('detalle_cotizacion_id[]', str(oferta)),
            ])
            plan = re.search(r'/planificacion/(\d+)$', url)
            assert plan, 'No se creó el borrador'
            plan_id = int(plan[1])
            sql(f'UPDATE proveedores SET activo=FALSE WHERE id={proveedor}')
            texto, _ = pedir('/proveedores?estado=todos')
            assert 'Inactivo' in texto
            enviar(f'/planificacion/{plan_id}', f'/planificacion/{plan_id}/aprobar', [])
            assert sql(f'SELECT estado FROM planes_compra WHERE id={plan_id}') == 'BORRADOR'
            assert sql('SELECT COUNT(*) FROM ordenes_compra') == '0'
            sql(f'UPDATE proveedores SET activo=TRUE WHERE id={proveedor}')
            enviar(f'/planificacion/{plan_id}', f'/planificacion/{plan_id}/aprobar', [])
            assert sql(f'SELECT estado FROM planes_compra WHERE id={plan_id}') == 'APROBADO'
            assert sql('SELECT COUNT(*) FROM ordenes_compra') == '1'
            paneles()
            print('OK: migraciones, catálogo, acceso, sesión entre procesos, inventario, ofertas y aprobación con proveedor activo/inactivo en PostgreSQL.')
        finally:
            if servidor is not None:
                servidor.terminate()
                servidor.wait(timeout=5)
            if pg_iniciado:
                subprocess.run([str(pg_bin / 'pg_ctl'), '-D', str(datos), '-m', 'fast', '-w', 'stop'], capture_output=True)


if __name__ == '__main__':
    main()
