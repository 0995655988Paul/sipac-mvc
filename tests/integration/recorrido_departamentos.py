"""Recorrido HTTP de roles, cuentas y solicitudes en bases temporales, nunca en Neon."""

import argparse
from concurrent.futures import ThreadPoolExecutor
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
    servidor = None
    servidores_extra = []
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
                def __init__(self, base=origen):
                    self.base = base
                    self.cookies = http.cookiejar.CookieJar()
                    self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.cookies), RedireccionLocal())

                def pedir(self, ruta, campos=None, estado=200):
                    data = urllib.parse.urlencode(campos, doseq=True).encode() if campos is not None else None
                    try:
                        respuesta = self.opener.open(self.base + ruta, data=data, timeout=20)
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
                         '/solicitudes/nueva', '/productos', '/inventario', '/inventario/reportes', '/proveedores', '/cotizaciones', '/presupuestos', '/planificacion']:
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
            for ruta in ['/usuarios', '/usuarios/nuevo', '/usuarios/1/editar', '/usuarios/1/actividad', '/inventario', '/inventario/reportes',
                         '/proveedores', '/cotizaciones', '/presupuestos', '/planificacion', '/planificacion/nueva', '/productos/nuevo',
                         f'/solicitudes/{1}/cotizar', '/api/productos/2/cotizaciones']:
                secretaria.pedir(ruta, estado=403)
            for ruta in ['/productos/guardar', '/productos/1/actualizar', '/productos/1/eliminar', '/proveedores/guardar',
                         '/cotizaciones/guardar', '/presupuestos/guardar', '/inventario/movimientos/guardar',
                         '/planificacion/guardar', '/planificacion/1/aprobar', '/solicitudes/1/plan', '/usuarios/guardar', '/usuarios/1/actualizar']:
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
            ofertas = json.loads(admin.pedir('/api/productos/2/cotizaciones')[0])['data']
            oferta = str(ofertas[0]['id'])
            otra_oferta = str(ofertas[1]['id'])
            detalle_id = int(sql(f'SELECT id FROM detalles_solicitud WHERE solicitud_id={solicitud}'))
            cotizar = f'/solicitudes/{solicitud}/cotizar'
            preparar = f'/solicitudes/{solicitud}/plan'
            cuerpo, _ = admin.pedir(cotizar)
            assert 'Comparación de proveedores' in cuerpo and 'Demanda revisada' in cuerpo

            def artefacto(nombre, cuerpo):
                if args.artifacts_dir:
                    args.artifacts_dir.mkdir(parents=True, exist_ok=True)
                    cuerpo = re.sub(r'(<link[^>]*href=")[^"]*("[^>]*>)', lambda m: m[1] + (args.artifacts_dir / 'sipac.css').resolve().as_uri() + m[2], cuerpo)
                    cuerpo = re.sub(r'(<script[^>]*src=")[^"]*("[^>]*>)', lambda m: m[1] + (args.artifacts_dir / 'cotizar-solicitud.js').resolve().as_uri() + m[2], cuerpo)
                    (args.artifacts_dir / nombre).write_text(cuerpo)
                    shutil.copy(root / 'public/css/sipac.css', args.artifacts_dir / 'sipac.css')
                    shutil.copy(root / 'public/js/cotizar-solicitud.js', args.artifacts_dir / 'cotizar-solicitud.js')
            artefacto('cotizar.html', cuerpo)

            def propuesta(cantidad='3', oferta_elegida=oferta, presupuesto='1', detalle=detalle_id):
                return [('presupuesto_id', presupuesto), (f'cantidades[{detalle}]', cantidad), (f'selecciones[{detalle}]', oferta_elegida)]

            admin.enviar(cotizar, preparar, propuesta(oferta_elegida=''), 422)
            oferta_ajena = str(json.loads(admin.pedir('/api/productos/3/cotizaciones')[0])['data'][0]['id'])
            admin.enviar(cotizar, preparar, propuesta(oferta_elegida=oferta_ajena), 422)
            admin.enviar(cotizar, preparar, propuesta(cantidad='-1'), 422)
            admin.enviar(cotizar, preparar, propuesta() + [('cantidades[999999]', '1')], 422)
            assert sql('SELECT COUNT(*) FROM cotizaciones_solicitud') == '0'
            cuerpo, url = admin.enviar(cotizar, preparar, propuesta() + [('total', '0.01'), ('usuario_id', str(sistemas_id))])
            plan_id = int(url.rsplit('/', 1)[-1])
            assert 'Impacto de la compra' in cuerpo and 'Aprobar solicitud y emitir órdenes' in cuerpo
            artefacto('plan-solicitud.html', cuerpo)
            assert sql(f'SELECT estado FROM solicitudes_materiales WHERE id={solicitud}') == 'PENDIENTE'
            assert sql(f'SELECT estado FROM planes_compra WHERE id={plan_id}') == 'BORRADOR'
            assert sql('SELECT COUNT(*) FROM ordenes_compra') == '0'
            assert sql(f'SELECT cantidad_sugerida FROM detalles_plan WHERE plan_id={plan_id}') == '5'
            assert abs(float(sql(f'SELECT costo_estimado FROM detalles_plan WHERE plan_id={plan_id}')) - 21.75) < .001
            cuerpo, _ = secretaria.pedir(f'/solicitudes/{solicitud}')
            assert 'Proveedores y cantidades cotizados' in cuerpo
            sistemas.pedir(f'/solicitudes/{solicitud}', estado=404)
            secretaria.pedir(f'/planificacion/{plan_id}', estado=403)
            cuerpo, _ = admin.pedir('/cotizaciones')
            assert 'Cotizaciones de solicitudes' in cuerpo

            _, url = admin.enviar(cotizar, preparar, propuesta('4', otra_oferta, '2'))
            assert url.endswith('/planificacion/' + str(plan_id))
            assert sql('SELECT COUNT(*) FROM cotizaciones_solicitud') == '1'
            assert sql(f'SELECT cantidad FROM detalles_solicitud WHERE id={detalle_id}') == '3'
            assert sql(f'SELECT cantidad_sugerida FROM detalles_plan WHERE plan_id={plan_id}') == '6'
            assert sql(f'SELECT presupuesto_id FROM planes_compra WHERE id={plan_id}') == '2'
            aprobar = f'/planificacion/{plan_id}/aprobar'
            # El precio, la disponibilidad y el presupuesto se revalidan al aprobar.
            sql(f'UPDATE detalle_cotizaciones SET precio_unitario=precio_unitario+1 WHERE id={otra_oferta}')
            cuerpo, _ = admin.enviar(f'/planificacion/{plan_id}', aprobar, [])
            assert 'El precio cambió' in cuerpo
            sql(f'UPDATE detalle_cotizaciones SET cantidad_disponible=1 WHERE id={otra_oferta}')
            admin.enviar(f'/planificacion/{plan_id}', aprobar, [])
            assert sql(f'SELECT estado FROM planes_compra WHERE id={plan_id}') == 'BORRADOR'
            sql(f'UPDATE detalle_cotizaciones SET cantidad_disponible=80 WHERE id={otra_oferta}')
            admin.enviar(cotizar, preparar, propuesta('4', otra_oferta, '2'))
            sql('UPDATE presupuestos SET monto_autorizado=0.01 WHERE id=2')
            admin.enviar(f'/planificacion/{plan_id}', aprobar, [])
            assert sql('SELECT COUNT(*) FROM ordenes_compra') == '0'
            sql('UPDATE presupuestos SET monto_autorizado=1800 WHERE id=2')
            admin.enviar(f'/planificacion/{plan_id}', aprobar, [])
            assert sql(f'SELECT estado FROM solicitudes_materiales WHERE id={solicitud}') == 'APROBADA'
            assert sql(f'SELECT resuelto_por FROM solicitudes_materiales WHERE id={solicitud}') == '1'
            assert sql('SELECT COUNT(*) FROM movimientos_inventario') == stock_antes
            assert sql('SELECT COUNT(*) FROM ordenes_compra') == '1'
            guardada = sql(f'SELECT resultado_json FROM cotizaciones_solicitud WHERE solicitud_id={solicitud}')
            evidencia = json.loads(guardada)
            assert evidencia['estado'] == 'APROBADO' and evidencia['detalles'][0]['cantidad_original'] == 3
            assert int(evidencia['detalles'][0]['consumo_estimado']) == 4
            assert abs(float(sql(f'SELECT total FROM ordenes_compra WHERE plan_id={plan_id}')) - evidencia['total']) < .001
            admin.enviar(f'/planificacion/{plan_id}', aprobar, [])
            assert sql('SELECT COUNT(*) FROM ordenes_compra') == '1'
            admin.enviar(cotizar, preparar, propuesta('5'), 422)
            sql(f'UPDATE detalle_cotizaciones SET precio_unitario=precio_unitario+5 WHERE id={otra_oferta}')
            cuerpo, _ = secretaria.pedir(f'/solicitudes/{solicitud}')
            assert 'Cotización conservada al aprobar' in cuerpo
            artefacto('cotizacion-aprobada.html', cuerpo)
            assert sql(f'SELECT resultado_json FROM cotizaciones_solicitud WHERE solicitud_id={solicitud}') == guardada
            admin.enviar('/solicitudes/nueva', f'/solicitudes/{solicitud}/resolver', [('estado', 'RECHAZADA'), ('observacion', 'Una resolución ya no puede cambiarse.')])
            assert sql(f'SELECT estado FROM solicitudes_materiales WHERE id={solicitud}') == 'APROBADA'
            admin.enviar(f'/solicitudes/{otra}', f'/solicitudes/{otra}/resolver', [('estado', 'APROBADA')])
            assert sql(f'SELECT estado FROM solicitudes_materiales WHERE id={otra}') == 'PENDIENTE'
            admin.enviar(f'/solicitudes/{otra}', f'/solicitudes/{otra}/resolver', [('estado', 'RECHAZADA'), ('observacion', '')])
            assert sql(f'SELECT estado FROM solicitudes_materiales WHERE id={otra}') == 'PENDIENTE'
            admin.enviar(f'/solicitudes/{otra}', f'/solicitudes/{otra}/resolver', [('estado', 'RECHAZADA'), ('observacion', 'La cantidad se revisará en el siguiente periodo.')])
            cuerpo, _ = sistemas.pedir(f'/solicitudes/{otra}')
            assert 'RECHAZADA' in cuerpo and 'siguiente periodo' in cuerpo

            # Rechazar una propuesta ya preparada cierra también el plan, sin compras.
            _, url = solicitar(secretaria, 'Otra compra para comprobar el rechazo del borrador.')
            rechazada = int(url.rsplit('/', 1)[-1])
            did = int(sql(f'SELECT id FROM detalles_solicitud WHERE solicitud_id={rechazada}'))
            _, url = admin.enviar(f'/solicitudes/{rechazada}/cotizar', f'/solicitudes/{rechazada}/plan', propuesta(detalle=did))
            plan_rechazado = int(url.rsplit('/', 1)[-1])
            admin.enviar(f'/planificacion/{plan_rechazado}', f'/solicitudes/{rechazada}/resolver', [('estado', 'RECHAZADA'), ('observacion', 'Compra duplicada; se rechaza esta propuesta.')])
            assert sql(f'SELECT estado FROM planes_compra WHERE id={plan_rechazado}') == 'RECHAZADO'
            admin.enviar(f'/planificacion/{plan_rechazado}', f'/planificacion/{plan_rechazado}/aprobar', [])
            assert sql('SELECT COUNT(*) FROM ordenes_compra') == '1'

            # Una solicitud cubierta por inventario no exige oferta ni emite órdenes.
            _, url = solicitar(secretaria, 'Un escritorio disponible para las actividades del departamento.', producto='1', cantidad='1')
            cubierto = int(url.rsplit('/', 1)[-1])
            did_cubierto = int(sql(f'SELECT id FROM detalles_solicitud WHERE solicitud_id={cubierto}'))
            _, url = admin.enviar(f'/solicitudes/{cubierto}/cotizar', f'/solicitudes/{cubierto}/plan', propuesta('1', '', detalle=did_cubierto))
            plan_cubierto = int(url.rsplit('/', 1)[-1])
            admin.enviar(f'/planificacion/{plan_cubierto}', f'/planificacion/{plan_cubierto}/aprobar', [])
            assert sql(f'SELECT estado FROM solicitudes_materiales WHERE id={cubierto}') == 'APROBADA'
            assert json.loads(sql(f'SELECT resultado_json FROM cotizaciones_solicitud WHERE solicitud_id={cubierto}'))['detalles'][0]['reserva_seguridad'] == 2
            assert sql('SELECT COUNT(*) FROM ordenes_compra') == '1'

            # Fallar al conservar la cotización revierte órdenes, análisis y resolución.
            _, url = solicitar(secretaria, 'Compra para comprobar una falla al guardar la cotización.')
            falla_id = int(url.rsplit('/', 1)[-1])
            did = int(sql(f'SELECT id FROM detalles_solicitud WHERE solicitud_id={falla_id}'))
            _, url = admin.enviar(f'/solicitudes/{falla_id}/cotizar', f'/solicitudes/{falla_id}/plan', propuesta(detalle=did))
            falla_plan = int(url.rsplit('/', 1)[-1])
            if pg:
                sql("CREATE FUNCTION falla_cotizacion() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'fallo de prueba'; END; $$")
                sql('CREATE TRIGGER falla_cotizacion BEFORE UPDATE ON cotizaciones_solicitud FOR EACH ROW EXECUTE FUNCTION falla_cotizacion()')
            else:
                sql("CREATE TRIGGER falla_cotizacion BEFORE UPDATE OF resultado_json ON cotizaciones_solicitud BEGIN SELECT RAISE(ABORT, 'fallo de prueba'); END")
            admin.enviar(f'/planificacion/{falla_plan}', f'/planificacion/{falla_plan}/aprobar', [], 500)
            assert sql('SELECT COUNT(*) FROM ordenes_compra') == '1'
            assert sql(f'SELECT estado FROM solicitudes_materiales WHERE id={falla_id}') == 'PENDIENTE'
            assert sql(f'SELECT estado FROM planes_compra WHERE id={falla_plan}') == 'BORRADOR'
            assert sql(f'SELECT COUNT(*) FROM analisis_presupuestarios WHERE plan_id={falla_plan}') == '0'
            sql('DROP TRIGGER falla_cotizacion' + (' ON cotizaciones_solicitud' if pg else ''))

            if pg:
                # Aprobar y rechazar compiten desde procesos y sesiones independientes.
                with socket.socket() as libre:
                    libre.bind(('127.0.0.1', 0))
                    puerto_extra = libre.getsockname()[1]
                base_extra = f'http://127.0.0.1:{puerto_extra}'
                segundo_servidor = subprocess.Popen([php, '-d', 'variables_order=EGPCS', '-S', f'127.0.0.1:{puerto_extra}', '-t', 'public',
                    'vendor/codeigniter4/framework/system/rewrite.php'], cwd=root, env=entorno, stdout=registro, stderr=registro)
                servidores_extra.append(segundo_servidor)
                for _ in range(80):
                    try:
                        with socket.create_connection(('127.0.0.1', puerto_extra), timeout=.2): break
                    except OSError: time.sleep(.05)
                rival = Cliente(base_extra)
                rival.login(entorno['SIPAC_ADMIN_CORREO'], entorno['SIPAC_ADMIN_CLAVE'])
                with ThreadPoolExecutor(max_workers=2) as pool:
                    tareas = [pool.submit(admin.enviar, f'/planificacion/{falla_plan}', f'/planificacion/{falla_plan}/aprobar', []),
                              pool.submit(rival.enviar, f'/planificacion/{falla_plan}', f'/solicitudes/{falla_id}/resolver',
                                  [('estado', 'RECHAZADA'), ('observacion', 'Rechazo concurrente de la solicitud de prueba.')])]
                    for tarea in tareas: tarea.result()
                estado = sql(f'SELECT estado FROM solicitudes_materiales WHERE id={falla_id}')
                assert estado in ('APROBADA', 'RECHAZADA')
                assert sql(f'SELECT estado FROM planes_compra WHERE id={falla_plan}') == ('APROBADO' if estado == 'APROBADA' else 'RECHAZADO')
                assert sql(f'SELECT COUNT(*) FROM ordenes_compra WHERE plan_id={falla_plan}') == ('1' if estado == 'APROBADA' else '0')
                assert sql(f'SELECT COUNT(*) FROM analisis_presupuestarios WHERE plan_id={falla_plan}') == ('1' if estado == 'APROBADA' else '0')
                assert sql(f'SELECT COUNT(*) FROM cotizaciones_solicitud WHERE plan_id={falla_plan} AND resultado_json IS NOT NULL') == ('1' if estado == 'APROBADA' else '0')

            # Las líneas de distintos proveedores generan órdenes agrupadas y una sola cotización.
            _, url = solicitar(secretaria, 'Papel y tinta para preparar documentos y reportes de Secretaría.', adicionales=[('producto_id[]', '7'), ('cantidad[]', '5')])
            multiple = int(url.rsplit('/', 1)[-1])
            did_papel = int(sql(f'SELECT id FROM detalles_solicitud WHERE solicitud_id={multiple} AND producto_id=2'))
            did_tinta = int(sql(f'SELECT id FROM detalles_solicitud WHERE solicitud_id={multiple} AND producto_id=7'))
            oferta_tinta = str(json.loads(admin.pedir('/api/productos/7/cotizaciones')[0])['data'][0]['id'])
            _, url = admin.enviar(f'/solicitudes/{multiple}/cotizar', f'/solicitudes/{multiple}/plan',
                propuesta(detalle=did_papel) + [(f'cantidades[{did_tinta}]', '5'), (f'selecciones[{did_tinta}]', oferta_tinta)])
            plan_multiple = int(url.rsplit('/', 1)[-1])
            admin.enviar(f'/planificacion/{plan_multiple}', f'/planificacion/{plan_multiple}/aprobar', [])
            assert sql(f'SELECT COUNT(*) FROM ordenes_compra WHERE plan_id={plan_multiple}') == '2'
            cotizacion_multiple = json.loads(sql(f'SELECT resultado_json FROM cotizaciones_solicitud WHERE solicitud_id={multiple}'))
            assert len(cotizacion_multiple['detalles']) == 2
            assert abs(float(sql(f'SELECT SUM(total) FROM ordenes_compra WHERE plan_id={plan_multiple}')) - cotizacion_multiple['total']) < .001

            # Registrar una oferta desde la comparación devuelve al administrador a su solicitud.
            fecha_hoy = sql('SELECT fecha_emision FROM cotizaciones ORDER BY id LIMIT 1')
            fecha_limite = sql('SELECT valida_hasta FROM cotizaciones ORDER BY id LIMIT 1')
            proveedor = sql(f'SELECT c.proveedor_id FROM cotizaciones c JOIN detalle_cotizaciones d ON d.cotizacion_id=c.id WHERE d.id={oferta}')
            _, url = admin.enviar(f'/cotizaciones/nueva?solicitud_id={falla_id}&producto_id=2', '/cotizaciones/guardar',
                [('solicitud_id', str(falla_id)), ('producto_id', '2'), ('proveedor_id', proveedor), ('fecha_emision', fecha_hoy),
                 ('valida_hasta', fecha_limite), ('cantidad_disponible', '100'), ('precio_unitario', '50.00'), ('costo_adicional_unitario', '0.10'), ('plazo_dias', '2')])
            if sql(f'SELECT estado FROM solicitudes_materiales WHERE id={falla_id}') == 'PENDIENTE':
                assert url.endswith(f'/solicitudes/{falla_id}/cotizar')
            assert sql('SELECT COUNT(*) FROM movimientos_inventario') == stock_antes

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
            # Reportes mensuales: fechas reales, cancelaciones y consumos por producto.
            sql("UPDATE ordenes_compra SET fecha_emision='2031-01-31'")
            primera_orden = sql('SELECT MIN(id) FROM ordenes_compra')
            sql(f"UPDATE ordenes_compra SET estado='CANCELADA' WHERE id={primera_orden}")
            sql("UPDATE movimientos_inventario SET fecha='2031-01-31' WHERE tipo='consumo'")
            sql('UPDATE productos SET activo=false WHERE id=2')
            total_reportado = float(sql("SELECT COALESCE(SUM(total),0) FROM ordenes_compra WHERE estado<>'CANCELADA'"))
            cuerpo, _ = admin.pedir('/inventario/reportes?mes=2031-01')
            assert 'Materiales utilizados · Enero de 2031' in cuerpo
            assert f'${total_reportado:,.2f}' in cuerpo
            assert 'Papel bond A4' in cuerpo
            assert 'Registrar entrada o consumo' not in cuerpo
            assert 'Total de compras:' in cuerpo and 'Importe comprometido' in cuerpo
            assert 'Total del año' not in cuerpo and 'class="metric-grid' not in cuerpo
            artefacto('reporte-inventario.html', cuerpo)
            cuerpo, _ = admin.pedir('/inventario/reportes?mes=2031-02')
            assert 'No hay consumos registrados en este mes.' in cuerpo
            admin.pedir('/inventario/reportes?mes=2031-13', estado=422)
            admin.pedir('/inventario/reportes?mes[]=2031-01', estado=422)
            sistemas.pedir('/inventario/reportes', estado=403)
            print('OK: reporte mensual, totales, meses sin datos, filtro y permisos.')
            print('OK: ' + ('PostgreSQL' if pg else 'SQLite') + ': permisos, solicitudes, comparación, edición sin duplicados, presupuesto, órdenes, cotización inmutable, rechazo, rollback y cuentas.')
        except Exception:
            if (carpeta / 'php.log').exists():
                print((carpeta / 'php.log').read_text()[-1200:])
            raise
        finally:
            for extra in servidores_extra:
                extra.terminate()
                extra.wait(timeout=5)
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
