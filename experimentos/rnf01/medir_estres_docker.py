from concurrent.futures import ThreadPoolExecutor
from datetime import datetime
from http.client import HTTPConnection
import json
import math
import os
from pathlib import Path
from statistics import mean
from threading import Barrier
from time import perf_counter


PORT = int(os.environ.get('PT01_PORT', '18780'))
CLIENTS = 50
ROUTES = ('/api/productos?porPagina=50', '/api/inventario/tablero',
          '/api/inventario/reposicion?limite=100')
scenario = os.environ['PT01_ESCENARIO']
turn = int(os.environ['PT01_SERIE'])
alerts = {'todos_en_alerta': 5000, 'uno_de_cinco': 1000}[scenario]


def fetch(route, headers, body=None):
    conn = HTTPConnection('127.0.0.1', PORT, timeout=20)
    try:
        conn.request('POST' if body else 'GET', route, body=body, headers=headers)
        response = conn.getresponse()
        return response.status, response.read()
    finally:
        conn.close()


credentials = json.dumps({'email': 'admin@pt01.invalid',
                          'password': os.environ['QA_ADMIN_PASSWORD']}).encode()
status, payload = fetch('/api/auth/login', {'Content-Type': 'application/json'}, credentials)
assert status == 200
auth = {'Authorization': 'Bearer ' + json.loads(payload)['accessToken']}
status, payload = fetch(ROUTES[1], auth)
board = json.loads(payload)
assert status == 200 and board['totalProductos'] == 5000
assert sum(board['movimientos'].values()) == 20000 and board['productosPorReponer'] == alerts


def burst(pool, route):
    start = Barrier(CLIENTS, timeout=12)

    def send(i):
        start.wait()
        clock = perf_counter()
        try:
            status, body = fetch(route, auth)
            error = None
        except (OSError, TimeoutError):
            status, body, error = 0, b'', 'Error de transporte'
        return {'cliente': i + 1, 'ms': (perf_counter() - clock) * 1000,
                'http': status, 'bytes': len(body), 'error': error}

    return list(pool.map(send, range(CLIENTS)))


rows = []
with ThreadPoolExecutor(max_workers=CLIENTS) as pool:
    for route in ROUTES:
        warmup = burst(pool, route)
        assert all(s['http'] == 200 for s in warmup)
        for number in range(1, 4):
            samples = burst(pool, route)
            latencies = sorted(s['ms'] for s in samples)
            errors = sum(s['http'] != 200 for s in samples)
            average = mean(latencies)
            rows.append({'ruta': route, 'rafaga': number, 'media_ms': average,
                         'p95_ms': latencies[math.ceil(.95 * CLIENTS) - 1],
                         'maximo_ms': latencies[-1], 'fallos': errors,
                         'cumple': average < 200 and errors == 0, 'muestras': samples})
            print(turn, scenario, route, number, round(average, 1), errors, flush=True)

result = {'fecha': datetime.now().astimezone().isoformat(), 'version_git': os.environ['PT01_VERSION'],
          'escenario': scenario, 'serie': turn, 'productos': 5000, 'movimientos': 20000,
          'productos_en_alerta': alerts, 'procesos_php_maximos': int(os.getenv('PT01_PROCESOS', '32')),
          'entorno': 'Docker local, Apache prefork, PHP 8.3 con OPcache, MySQL 8.4, cliente Windows',
          'criterio': 'Media de cada ráfaga de 50 solicitudes inferior a 200 ms, sin errores',
          'rafagas': rows}
path = Path(os.environ['PT01_OUTPUT']) / f'docker_{turn}_{scenario}.json'
path.write_text(json.dumps(result, ensure_ascii=False, indent=2), encoding='utf-8')
