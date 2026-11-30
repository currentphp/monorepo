#!/usr/bin/env python3
"""Prepare and check a disposable playground with one real Octane worker."""
from pathlib import Path
import argparse
import json
import os
import secrets
import shutil
import socket
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.request

repo = Path(__file__).resolve().parents[4]
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('action', choices=['prepare', 'check'])
parser.add_argument('directory', type=Path, help='dedicated, initially empty fixture directory')
args = parser.parse_args()
sandbox = args.directory.resolve()
app = sandbox / 'apps/playground'
marker = sandbox / '.current-octane-fixture'
env = {
    **os.environ,
    'COMPOSER_HOME': str(sandbox / 'composer-home'),
    'COMPOSER_CACHE_DIR': str(sandbox / 'composer-cache'),
    'APP_ENV': 'testing',
    'APP_KEY': 'base64:MDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDA=',
    'APP_CONFIG_CACHE': str(sandbox / 'config-cache.php'),
    'APP_ROUTES_CACHE': str(sandbox / 'routes-cache.php'),
    'APP_SERVICES_CACHE': str(sandbox / 'services-cache.php'),
    'APP_PACKAGES_CACHE': str(sandbox / 'packages-cache.php'),
    'DB_CONNECTION': 'sqlite',
    'DB_DATABASE': ':memory:',
    'DB_URL': '',
    'CACHE_STORE': 'array',
    'SESSION_DRIVER': 'array',
    'QUEUE_CONNECTION': 'sync',
}


def run(*command):
    subprocess.run(command, cwd=app, env=env, check=True)


def free_port():
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        return sock.getsockname()[1]


def get_json(url):
    try:
        with urllib.request.urlopen(url, timeout=5) as response:
            return json.load(response)
    except urllib.error.HTTPError as error:
        body = error.read().decode('utf-8', errors='replace')
        raise RuntimeError(f'{url} returned HTTP {error.code}: {body[:2000]}') from error


if args.action == 'prepare':
    if not sandbox.is_dir() or any(sandbox.iterdir()):
        raise SystemExit('Prepare requires an existing, empty fixture directory.')
    subprocess.run(['git', 'status', '--short'], cwd=repo, check=True, stdout=subprocess.DEVNULL)
    tracked = subprocess.check_output(
        ['git', 'ls-files', '-z', '--', 'apps/playground', 'packages/current'], cwd=repo,
    )
    for raw in tracked.split(b'\0'):
        if not raw:
            continue
        relative = Path(os.fsdecode(raw))
        source = repo / relative
        if source.is_symlink() or not source.is_file():
            raise RuntimeError(f'Cannot copy tracked fixture input: {source}')
        destination = sandbox / relative
        destination.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(source, destination)
    run(
        'composer', 'require', '--dev', 'laravel/octane:^2.26',
        'spiral/roadrunner-cli:^2.7', 'spiral/roadrunner-http:^4.2',
        '--with-all-dependencies', '--minimal-changes', '--no-interaction',
        '--no-plugins', '--no-scripts', '--no-progress',
    )
    run('vendor/bin/rr', 'get-binary', '--no-interaction')
    token = secrets.token_hex(16)
    with (app / 'routes/web.php').open('a') as routes:
        routes.write(f"\nRoute::get('/_current-worker-{token}', fn () => response()->json(['pid' => getmypid()]));\n")
    run('php', 'artisan', 'package:discover', '--no-interaction')
    run('php', 'artisan', 'octane:install', '--server=roadrunner', '--no-interaction')
    marker.write_text(token)
    print(f'Prepared isolated Octane fixture: {sandbox}')
else:
    if not marker.is_file() or not (app / 'vendor/autoload.php').is_file() or not (app / 'rr').is_file():
        raise SystemExit('Fixture is not prepared; run the prepare action in an empty directory first.')
    token = marker.read_text()
    if len(token) != 32 or any(character not in '0123456789abcdef' for character in token):
        raise SystemExit('Fixture marker is invalid; prepare a new fixture.')
    with tempfile.TemporaryDirectory(prefix='run-', dir=sandbox) as temporary:
        runtime = Path(temporary)
        database = runtime / 'test.sqlite'
        database.touch()
        env['DB_DATABASE'] = str(database)
        run('php', 'artisan', 'migrate', '--force', '--no-interaction')
        port = free_port()
        rpc_port = free_port()
        while rpc_port == port:
            rpc_port = free_port()
        base = f'http://127.0.0.1:{port}'
        log_path = runtime / 'octane.log'
        with log_path.open('w+') as log:
            server = subprocess.Popen(
                ['php', 'artisan', 'octane:start', '--server=roadrunner', '--host=127.0.0.1',
                 f'--port={port}', f'--rpc-port={rpc_port}', '--workers=1', '--no-interaction'],
                cwd=app, env=env, stdout=log, stderr=subprocess.STDOUT,
            )
            try:
                for _ in range(100):
                    if server.poll() is not None:
                        raise RuntimeError('Octane exited before accepting requests')
                    try:
                        worker = get_json(f'{base}/_current-worker-{token}')['pid']
                        break
                    except urllib.error.URLError:
                        time.sleep(0.1)
                else:
                    raise RuntimeError('Octane did not start')

                for identifier, title in [('42', 'Project Apollo'), ('77', 'Project Artemis'), ('42', 'Project Apollo')]:
                    result = get_json(f'{base}/projects/{identifier}?view=json')
                    if result['pageId'] != 'projects.show' or result['subjectId'] != identifier or result['title'] != title:
                        raise AssertionError(f'Unexpected Current response: {result}')
                    if get_json(f'{base}/_current-worker-{token}')['pid'] != worker:
                        raise AssertionError('The Octane worker restarted during the test')
                print('Octane: 3 sequential requests passed in one worker')
                run('composer', 'show', 'laravel/octane', '--no-plugins')
                run('./rr', '--version')
            except Exception:
                log.flush()
                print(log_path.read_text(), file=sys.stderr)
                raise
            finally:
                if server.poll() is None:
                    stopped = subprocess.run(
                        ['php', 'artisan', 'octane:stop', '--no-interaction'],
                        cwd=app, env=env, check=False,
                    )
                    if stopped.returncode != 0 and server.poll() is None:
                        server.terminate()
                    try:
                        server.wait(timeout=10)
                    except subprocess.TimeoutExpired:
                        server.kill()
                        server.wait()
                        raise RuntimeError('Octane did not stop gracefully')
