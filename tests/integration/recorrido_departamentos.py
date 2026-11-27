"""Recorrido HTTP de roles, cuentas y solicitudes en bases temporales, nunca en Neon."""

import argparse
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
    args = parser.parse_args()
    root = Path(__file__).resolve().parents[2]
    php = shutil.which('php')
    servidor = None
    pg_iniciado = False
    original = root / 'writable/sipac.db'
    huella = hashlib.sha256(original.read_bytes()).hexdigest() if original.exists() else None

    def comando(*cmd, **kwargs):
        result = subprocess.run(cmd, capture_output=True, text=True, **kwargs)
        assert result.returncode == 0, result.stdout + result.stderr
        return result.stdout.strip()

    with tempfile.TemporaryDirectory(prefix='sipac-departamentos-', dir='/private/tmp') as temporal:
        carpeta = Path(temporal)
        pg = args.pg_bin.resolve() if args.pg_bin else None
        datos = carpeta / 'pg'
        registro = None
        sqlite_path = carpeta / 'test.db'
        try:
            with socket.socket() as libre:
                libre.bind(('127.0.0.1', 0))
                puerto = libre.getsockname()[1]
            origen = f'http://127.0.0.1:{puerto}'
            entorno = dict(os.environ)
            entorno.update({'CI_ENVIRONMENT': 'production', 'SIPAC_DEPLOYMENT': '', 'VERCEL': '',
                'SIPAC_DATABASE_URL': '', 'DATABASE_URL': '', 'DATABASE_URL_UNPOOLED': '',
                'SIPAC_BASE_URL': origen + '/', 'SIPAC_WRITABLE_PATH': str(carpeta / 'writable'),
                'app.indexPage': '', 'app.forceGlobalSecureRequests': 'false', 'cookie.secure': 'false',
                'SIPAC_ADMIN_CORREO': 'admin@prueba.example', 'SIPAC_ADMIN_CLAVE': 'Prueba-Roles-2026!' + secrets.token_hex(4),
                'database.default.DBDriver': 'SQLite3', 'database.default.database': str(carpeta / 'test.db'),
                'database.default.DBPrefix': ''})
            if pg:
                comando(str(pg / 'initdb'), '-D', str(datos), '-U', 'sipac', '--auth=trust', '--no-locale', '--encoding=UTF8')
                comando(str(pg / 'pg_ctl'), '-D', str(datos), '-l', str(carpeta / 'postgres.log'), '-o',
                    f"-k {carpeta} -c listen_addresses='' -p 55438", '-w', 'start')
                pg_iniciado = True
                entorno.pop('database.default.DBDriver')
                entorno.pop('database.default.database')
                entorno['SIPAC_DATABASE_URL'] = 'postgresql://sipac@localhost:55438/postgres?' + urllib.parse.urlencode({'host': str(carpeta), 'sslmode': 'disable'})

            def sql(query):
                if pg:
                    return comando(str(pg / 'psql'), '-h', str(carpeta), '-p', '55438', '-U', 'sipac', '-d', 'postgres', '-v', 'ON_ERROR_STOP=1', '-Atc', query)
                with sqlite3.connect(sqlite_path) as db:
                    filas = db.execute(query).fetchall()
                    return '\n'.join('|'.join('' if v is None else str(v) for v in fila) for fila in filas)

            for sub in ['cache', 'logs', 'session', 'uploads', 'debugbar']:
                (carpeta / 'writable' / sub).mkdir(parents=True, exist_ok=True)
            comando(php, '-d', 'variables_order=EGPCS', 'spark', 'migrate', '--all', cwd=root, env=entorno)
            comando(php, '-d', 'variables_order=EGPCS', 'spark', 'db:seed', 'DatabaseSeeder', cwd=root, env=entorno)
            if not pg:
                candidatas = list(carpeta.rglob('*.db'))
                assert len(candidatas) == 1, 'La base de prueba debe estar dentro de la carpeta temporal: ' + str(candidatas)
                sqlite_path = candidatas[0]
            registro = (carpeta / 'php.log').open('w')
            servidor = subprocess.Popen([php, '-d', 'variables_order=EGPCS', '-S', f'127.0.0.1:{puerto}', '-t', 'public',
                'vendor/codeigniter4/framework/system/rewrite.php'], cwd=root, env=entorno, stdout=registro, stderr=registro)
            for _ in range(80):
                try:
                    with socket.create_connection(('127.0.0.1', puerto), timeout=.2):
                        break
                except OSError:
                    time.sleep(.05)
            else:
                raise AssertionError('No arrancó PHP')

            class RedireccionLocal(urllib.request.HTTPRedirectHandler):
                def redirect_request(self, req, fp, code, msg, headers, newurl):
                    assert newurl.startswith(origen + '/'), 'La prueba intentó salir del servidor temporal'
                    return super().redirect_request(req, fp, code, msg, headers, newurl)

            class Cliente:
                def __init__(self):
                    self.cookies = http.cookiejar.CookieJar()
                    self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.cookies), RedireccionLocal())

                def pedir(self, ruta, campos=None, estado=200):
                    data = urllib.parse.urlencode(campos, doseq=True).encode() if campos is not None else None
                    try:
                        respuesta = self.opener.open(origen + ruta, data=data, timeout=20)
                    except urllib.error.HTTPError as error:
                        respuesta = error
                    cuerpo = respuesta.read().decode()
                    assert respuesta.status == estado, f'{ruta}: HTTP {respuesta.status}, esperaba {estado}: {cuerpo[:1200]}'
                    return cuerpo, respuesta.geturl()

                def enviar(self, formulario, destino, campos, estado=200):
                    cuerpo, _ = self.pedir(formulario)
                    token = re.search(r'name="sipac_csrf"[^>]*value="([^"]+)"', cuerpo)
                    assert token, formulario + ': falta CSRF'
                    return self.pedir(destino, [('sipac_csrf', html.unescape(token[1]))] + list(campos), estado)

                def login(self, correo, clave):
                    _, url = self.enviar('/', '/login', [('correo', correo), ('password', clave)])
                    assert url.endswith('/panel'), 'No inició sesión: ' + url

            admin = Cliente()
            admin.login(entorno['SIPAC_ADMIN_CORREO'], entorno['SIPAC_ADMIN_CLAVE'])
            for ruta in ['/usuarios', '/usuarios/nuevo', '/usuarios/1/editar', '/usuarios/1/actividad', '/solicitudes',
                         '/solicitudes/nueva', '/productos', '/inventario', '/proveedores', '/cotizaciones', '/presupuestos', '/planificacion']:
                admin.pedir(ruta)

            clave = 'Departamento-Prueba-2026!' + secrets.token_hex(4)
            def cuenta(nombre, correo, rol='USUARIO', activa='1', password=clave):
                return [('nombre', nombre), ('correo', correo), ('rol', rol), ('activo', activa),
                    ('password', password), ('confirmar_password', password)]

            admin.enviar('/usuarios/nuevo', '/usuarios/guardar', cuenta('Secretaría', 'secretaria@prueba.example'))
            admin.enviar('/usuarios/nuevo', '/usuarios/guardar', cuenta('Sistemas', 'sistemas@prueba.example'))
            secretaria_id = int(sql("SELECT id FROM usuarios WHERE correo='secretaria@prueba.example'"))
            sistemas_id = int(sql("SELECT id FROM usuarios WHERE correo='sistemas@prueba.example'"))
            assert sql(f'SELECT rol FROM usuarios WHERE id={secretaria_id}') == 'USUARIO'
            assert sql(f'SELECT clave_hash FROM usuarios WHERE id={secretaria_id}') != clave
            antes = sql('SELECT COUNT(*) FROM usuarios')
            admin.enviar('/usuarios/nuevo', '/usuarios/guardar', cuenta('Rol inválido', 'invalido@prueba.example', 'SUPERADMIN'), 422)
            admin.enviar('/usuarios/nuevo', '/usuarios/guardar', cuenta('Repetido', 'secretaria@prueba.example'), 422)
            assert sql('SELECT COUNT(*) FROM usuarios') == antes

            secretaria, sistemas = Cliente(), Cliente()
            secretaria.login('secretaria@prueba.example', clave)
            sistemas.login('sistemas@prueba.example', clave)
            cuerpo, _ = secretaria.pedir('/panel')
            assert 'MI DEPARTAMENTO' in cuerpo and 'Secretaría' in cuerpo
            cuerpo, _ = secretaria.pedir('/productos')
            assert '/productos/nuevo' not in cuerpo and '/productos/1/editar' not in cuerpo
            for ruta in ['/usuarios', '/usuarios/nuevo', '/usuarios/1/editar', '/usuarios/1/actividad', '/inventario',
                         '/proveedores', '/cotizaciones', '/presupuestos', '/planificacion', '/planificacion/nueva', '/productos/nuevo',
                         '/api/productos/2/cotizaciones']:
                secretaria.pedir(ruta, estado=403)
            for ruta in ['/productos/guardar', '/productos/1/actualizar', '/productos/1/eliminar', '/proveedores/guardar',
                         '/cotizaciones/guardar', '/presupuestos/guardar', '/inventario/movimientos/guardar',
                         '/planificacion/guardar', '/planificacion/1/aprobar', '/usuarios/guardar', '/usuarios/1/actualizar']:
                secretaria.enviar('/solicitudes/nueva', ruta, [], 403)

            def solicitar(cliente, texto, producto='2', cantidad='3', adicionales=()):
                return cliente.enviar('/solicitudes/nueva', '/solicitudes/guardar',
                    [('justificacion', texto), ('producto_id[]', producto), ('cantidad[]', cantidad)] + list(adicionales))

            _, url = solicitar(secretaria, 'Papel para los trámites de Secretaría.', adicionales=[('usuario_id', str(sistemas_id)), ('estado', 'APROBADA')])
            solicitud = int(url.rsplit('/', 1)[-1])
            assert sql(f'SELECT usuario_id FROM solicitudes_materiales WHERE id={solicitud}') == str(secretaria_id)
            assert sql(f'SELECT estado FROM solicitudes_materiales WHERE id={solicitud}') == 'PENDIENTE'
            _, url = solicitar(sistemas, 'Papel para las actividades de Sistemas.')
            otra = int(url.rsplit('/', 1)[-1])
            secretaria.pedir(f'/solicitudes/{otra}', estado=404)
            sistemas.pedir(f'/solicitudes/{solicitud}', estado=404)
            cuerpo, _ = secretaria.pedir('/solicitudes')
            assert f'href="{origen}/solicitudes/{otra}"' not in html.unescape(cuerpo)
            antes = sql('SELECT COUNT(*) FROM solicitudes_materiales')
            secretaria.enviar('/solicitudes/nueva', '/solicitudes/guardar',
                [('justificacion', 'Necesidad con un producto repetido.'), ('producto_id[]', '2'), ('producto_id[]', '2'), ('cantidad[]', '1'), ('cantidad[]', '1')], 422)
            secretaria.enviar('/solicitudes/nueva', '/solicitudes/guardar',
                [('justificacion', 'Necesidad con una cantidad incorrecta.'), ('producto_id[]', '2'), ('cantidad[]', '-3')], 422)
            assert sql('SELECT COUNT(*) FROM solicitudes_materiales') == antes

            secretaria.enviar('/solicitudes/nueva', f'/solicitudes/{solicitud}/resolver', [('estado', 'APROBADA')], 403)
            stock_antes = sql('SELECT COUNT(*) FROM movimientos_inventario')
            admin.enviar(f'/solicitudes/{solicitud}', f'/solicitudes/{solicitud}/resolver', [('estado', 'APROBADA'), ('observacion', 'Autorizado para trámites del departamento.')])
            assert sql(f'SELECT estado FROM solicitudes_materiales WHERE id={solicitud}') == 'APROBADA'
            assert sql(f'SELECT resuelto_por FROM solicitudes_materiales WHERE id={solicitud}') == '1'
            assert sql('SELECT COUNT(*) FROM movimientos_inventario') == stock_antes
            assert sql('SELECT COUNT(*) FROM ordenes_compra') == '0'
            admin.enviar('/solicitudes/nueva', f'/solicitudes/{solicitud}/resolver', [('estado', 'RECHAZADA'), ('observacion', 'Una resolución ya no puede cambiarse.')])
            assert sql(f'SELECT estado FROM solicitudes_materiales WHERE id={solicitud}') == 'APROBADA'
            admin.enviar(f'/solicitudes/{otra}', f'/solicitudes/{otra}/resolver', [('estado', 'RECHAZADA'), ('observacion', '')])
            assert sql(f'SELECT estado FROM solicitudes_materiales WHERE id={otra}') == 'PENDIENTE'
            admin.enviar(f'/solicitudes/{otra}', f'/solicitudes/{otra}/resolver', [('estado', 'RECHAZADA'), ('observacion', 'La cantidad se revisará en el siguiente periodo.')])
            cuerpo, _ = sistemas.pedir(f'/solicitudes/{otra}')
            assert 'RECHAZADA' in cuerpo and 'siguiente periodo' in cuerpo

            admin.enviar('/usuarios/1/editar', '/usuarios/1/actualizar', cuenta('Administrador', entorno['SIPAC_ADMIN_CORREO'], 'USUARIO', password=''), 422)
            admin.enviar('/usuarios/1/editar', '/usuarios/1/actualizar', cuenta('Administrador', entorno['SIPAC_ADMIN_CORREO'], 'ADMIN', '0', ''), 422)
            assert sql('SELECT rol FROM usuarios WHERE id=1') == 'ADMIN'
            admin.enviar(f'/usuarios/{secretaria_id}/editar', f'/usuarios/{secretaria_id}/actualizar', cuenta('Secretaría', 'secretaria@prueba.example', 'ADMIN', password=''))
            secretaria.pedir('/usuarios')
            admin.enviar(f'/usuarios/{secretaria_id}/editar', f'/usuarios/{secretaria_id}/actualizar', cuenta('Secretaría', 'secretaria@prueba.example', password=''))
            secretaria.pedir('/usuarios', estado=403)
            admin.enviar(f'/usuarios/{secretaria_id}/editar', f'/usuarios/{secretaria_id}/actualizar', cuenta('Secretaría', 'secretaria@prueba.example', activa='0', password=''))
            _, url = secretaria.pedir('/solicitudes')
            assert url == origen + '/', 'La sesión de la cuenta desactivada sigue abierta'
            nueva_clave = 'Cambio-Seguro-2026!' + secrets.token_hex(4)
            admin.enviar(f'/usuarios/{sistemas_id}/editar', f'/usuarios/{sistemas_id}/actualizar', cuenta('Sistemas', 'sistemas@prueba.example', password=nueva_clave))
            _, url = sistemas.pedir('/solicitudes')
            assert url == origen + '/', 'La contraseña anterior conserva una sesión activa'
            sistemas.login('sistemas@prueba.example', nueva_clave)
            cuerpo, _ = admin.pedir(f'/usuarios/{secretaria_id}/actividad')
            assert 'Envió una solicitud' in cuerpo and 'Inició sesión' in cuerpo
            eventos = sql('SELECT detalle FROM actividad_usuarios')
            assert clave not in eventos and nueva_clave not in eventos and entorno['SIPAC_ADMIN_CLAVE'] not in eventos
            assert int(sql('SELECT COUNT(*) FROM actividad_usuarios')) > 20
            print('OK: ' + ('PostgreSQL' if pg else 'SQLite') + ': cuentas, contraseñas, permisos GET/POST, solicitudes propias, aprobación/rechazo, actividad y revocación de sesiones.')
        except Exception:
            if (carpeta / 'php.log').exists():
                print((carpeta / 'php.log').read_text()[-7000:])
            raise
        finally:
            if servidor:
                servidor.terminate()
                servidor.wait(timeout=5)
            if registro:
                registro.close()
            if pg_iniciado:
                subprocess.run([str(pg / 'pg_ctl'), '-D', str(datos), '-m', 'fast', '-w', 'stop'], capture_output=True)
            assert huella == (hashlib.sha256(original.read_bytes()).hexdigest() if original.exists() else None), 'La base local del propietario cambió'


if __name__ == '__main__':
    main()
